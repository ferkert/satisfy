<?php

namespace Playbloom\Security;

use Playbloom\Model\Configuration;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Lock\LockFactory;

/**
 * Reads and writes the user accounts in users.json:
 * {"<username>": {"password": "<hash>", "admin": true|false}, …}
 *
 * Writes hold the "users" lock and replace the file atomically with mode 0600. A relative path
 * is resolved against the project root. The file must be neither in the document root nor in
 * the output directory, where the web server or Satisfy would serve it.
 */
class UserStore
{
    private readonly Filesystem $filesystem;

    private readonly string $filename;

    public function __construct(
        #[Autowire('%users_filename%')]
        string $filename,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly LockFactory $usersLockFactory,
    ) {
        $this->filesystem = new Filesystem();
        $this->filename = Path::makeAbsolute($filename, $projectDir);
    }

    public function find(string $username): ?User
    {
        return $this->load()[$username] ?? null;
    }

    /**
     * @return array<string, User> users by username
     */
    public function all(): array
    {
        return $this->load();
    }

    /**
     * Adds the user, or replaces the user with the same username.
     */
    public function save(User $user): void
    {
        $this->write(static function (array $users) use ($user): array {
            $users[$user->getUserIdentifier()] = $user;

            return $users;
        });
    }

    /**
     * @return bool false if there was no such user
     */
    public function remove(string $username): bool
    {
        $removed = false;
        $this->write(static function (array $users) use ($username, &$removed): array {
            $removed = isset($users[$username]);
            unset($users[$username]);

            return $users;
        });

        return $removed;
    }

    /**
     * @param callable(array<string, User>): array<string, User> $change
     */
    private function write(callable $change): void
    {
        $filename = $this->getFilename();
        $lock = $this->usersLockFactory->createLock('users');
        if (!$lock->acquire(true)) {
            throw new IOException('Cannot acquire the lock for the users file.');
        }

        try {
            // read again under the lock, so a concurrent change is not lost
            $before = $this->load();
            $users = $change($before);
            if ($users === $before) {
                return;
            }

            $data = [];
            foreach ($users as $username => $user) {
                $data[$username] = ['password' => $user->getPassword(), 'admin' => $user->isAdmin()];
            }
            $json = json_encode((object) $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            if (!$this->filesystem->exists($filename)) {
                // create the file with its final mode, dumpFile() then keeps it
                $this->filesystem->touch($filename);
                $this->filesystem->chmod($filename, 0600);
            }
            $this->filesystem->dumpFile($filename, $json . "\n");
            $this->filesystem->chmod($filename, 0600);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, User>
     */
    private function load(): array
    {
        $filename = $this->getFilename();
        if (!$this->filesystem->exists($filename)) {
            return [];
        }

        $content = file_get_contents($filename);
        if (false === $content) {
            throw new IOException(sprintf('Cannot read the users file "%s".', $filename), 0, null, $filename);
        }
        if ('' === trim($content)) {
            return [];
        }

        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \UnexpectedValueException(sprintf('The users file "%s" must contain a JSON object.', $filename));
        }

        $users = [];
        foreach ($data as $username => $entry) {
            $username = (string) $username;
            if (!is_array($entry) || !is_string($entry['password'] ?? null)) {
                throw new \UnexpectedValueException(
                    sprintf('Invalid entry for user "%s" in "%s".', $username, $filename),
                );
            }
            $users[$username] = new User($username, $entry['password'], true === ($entry['admin'] ?? false));
        }

        return $users;
    }

    private function getFilename(): string
    {
        foreach (['public', Configuration::OUTPUT_DIR] as $servedDir) {
            if (Path::isBasePath(Path::join($this->projectDir, $servedDir), $this->filename)) {
                throw new \LogicException(
                    sprintf('The users file "%s" must not be inside "%s".', $this->filename, $servedDir),
                );
            }
        }

        return $this->filename;
    }
}
