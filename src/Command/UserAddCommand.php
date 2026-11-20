<?php

namespace Playbloom\Command;

use Playbloom\Security\User;
use Playbloom\Security\UserStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'satisfy:user:add',
    description: 'Add a user, or set a new password and role for an existing user',
)]
class UserAddCommand extends Command
{
    public const USERNAME_PATTERN = '/^[a-zA-Z0-9._-]+$/D';

    public const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private readonly UserStore $store,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('username', InputArgument::REQUIRED, 'Username (letters, digits, ".", "_" and "-")')
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Allow the user to manage the repository under /admin')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command asks for the password twice, hidden, and stores
                only its hash. Every user can read the package page and install packages with Composer;
                <comment>--admin</comment> also allows managing the repository.

                For an existing user, it replaces the password and the role:

                  <info>php %command.full_name% alice --admin</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $username = (string) $input->getArgument('username');
        $admin = (bool) $input->getOption('admin');

        if (!preg_match(self::USERNAME_PATTERN, $username)) {
            $io->error('The username may only contain letters, digits, ".", "_" and "-".');

            return Command::INVALID;
        }
        if (!$input->isInteractive()) {
            $io->error('This command asks for the password and needs an interactive terminal.');

            return Command::FAILURE;
        }

        $password = (string) $io->askQuestion(
            $this->createPasswordQuestion('Password')
                ->setValidator(static function (?string $value): string {
                    if (mb_strlen((string) $value) < self::MIN_PASSWORD_LENGTH) {
                        throw new \InvalidArgumentException(sprintf('The password must have at least %d characters.', self::MIN_PASSWORD_LENGTH));
                    }

                    return (string) $value;
                })
                // limited, so an input without more lines (a pipe, /dev/null) cannot loop forever
                ->setMaxAttempts(3)
        );
        $repeated = (string) $io->askQuestion($this->createPasswordQuestion('Repeat the password'));
        if (!hash_equals($password, $repeated)) {
            $io->error('The passwords do not match.');

            return Command::FAILURE;
        }

        $exists = null !== $this->store->find($username);
        $hash = $this->passwordHasher->hashPassword(new User($username, '', $admin), $password);
        $this->store->save(new User($username, $hash, $admin));

        $io->success(sprintf(
            '%s %s "%s".',
            $exists ? 'Updated' : 'Added',
            $admin ? 'admin' : 'user',
            $username
        ));

        return Command::SUCCESS;
    }

    private function createPasswordQuestion(string $label): Question
    {
        return (new Question($label))
            ->setHidden(true)
            // never echo the password if the terminal cannot hide it
            ->setHiddenFallback(false);
    }
}
