<?php

declare(strict_types=1);

namespace Playbloom\Command;

use Playbloom\Security\UserStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'satisfy:user:remove',
    description: 'Remove a user',
)]
class UserRemoveCommand extends Command
{
    public function __construct(private readonly UserStore $store)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('username', InputArgument::REQUIRED, 'Username');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $username = (string) $input->getArgument('username');

        if (!$this->store->remove($username)) {
            $io->error(sprintf('There is no user "%s".', $username));

            return Command::FAILURE;
        }

        $io->success(sprintf('Removed user "%s". Their browser sessions end with the next request.', $username));

        return Command::SUCCESS;
    }
}
