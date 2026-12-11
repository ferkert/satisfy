<?php

namespace Ferkert\Tests\Traits;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs the console commands of the application in a KernelTestCase.
 */
trait ConsoleTrait
{
    protected static function createCommandTester(string $name): CommandTester
    {
        self::getContainer();

        return new CommandTester(new Application(self::$kernel)->find($name));
    }

    /**
     * The output with every run of whitespace as one space, since SymfonyStyle wraps its blocks
     * at the width of the terminal.
     */
    protected static function getDisplay(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
