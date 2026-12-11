<?php

declare(strict_types=1);

namespace Playbloom\Command;

use Composer\Satis\Console\Application;
use Playbloom\Model\Configuration;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'satisfy:rebuild',
    description: 'Rebuild composer packages when config is changed or definitions is outdated',
)]
class RebuildCommand extends Command
{
    public function __construct(
        #[Autowire('%satis_filename%')]
        private readonly string $satisFilename,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setHelp('')
            ->addArgument('file', InputArgument::OPTIONAL, 'Json file to use', './satis.json')
            ->addArgument(
                'packages',
                InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
                'Packages that should be built. If not provided, all packages are built.'
            )
            ->addOption(
                'lifetime',
                'l',
                InputOption::VALUE_OPTIONAL,
                'Maximum lifetime of composer definitions in seconds'
            );
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $configFile = $this->satisFilename;
        $lifetime = (int)$input->getOption('lifetime');
        $outputDir = $this->projectDir . '/' . Configuration::OUTPUT_DIR;
        $packagesFile = $outputDir . '/packages.json';

        if (!empty($lifetime) && is_file($configFile) && is_file($packagesFile)) {
            $modifiedAt = filemtime($configFile);
            $lastUpdate = filemtime($packagesFile);
            if ($modifiedAt < $lastUpdate && time() - $lastUpdate < $lifetime) {
                return 0;
            }
        }
        $satisInput = new ArrayInput([
            'command' => 'build',
            'file' => $configFile,
            'output-dir' => $outputDir,
            'packages' => $input->getArgument('packages'),
            '--skip-errors' => true,
        ]);
        $application = new Application();

        return $application->doRun($satisInput, $output);
    }
}
