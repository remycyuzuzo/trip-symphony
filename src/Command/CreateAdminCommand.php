<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\AdminUserRepository;
use App\Security\AdminAccounts;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:admin:create', description: 'Create a new administrator from a trusted terminal.')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly AdminUserRepository $users,
        private readonly AdminAccounts $accounts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email address used to sign in.')
            ->addArgument('name', InputArgument::REQUIRED, 'Administrator display name.')
            ->addOption('super-admin', mode: InputOption::VALUE_NONE, description: 'Create an administrator who can manage accounts.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $name = trim((string) $input->getArgument('name'));

        if (!filter_var($email, \FILTER_VALIDATE_EMAIL) || \strlen($email) > 180 || '' === $name || mb_strlen($name) > 100) {
            $io->error('Enter a valid email address and a name of 1–100 characters.');

            return self::INVALID;
        }

        if (!$input->isInteractive()) {
            $io->error('Run this command interactively to enter the password in a hidden prompt.');

            return self::INVALID;
        }

        if (null !== $this->users->findOneBy(['email' => $email])) {
            $io->error('An administrator already uses that email address.');

            return self::FAILURE;
        }

        $password = $this->askPassword('Password (at least 15 characters): ', $input, $output);
        if (mb_strlen($password) < 15 || \strlen($password) > 72 || str_contains($password, "\0")) {
            $io->error('Use at least 15 characters and at most 72 bytes.');

            return self::INVALID;
        }

        if (!hash_equals($password, $this->askPassword('Confirm password: ', $input, $output))) {
            $io->error('The passwords do not match.');

            return self::INVALID;
        }

        try {
            $this->accounts->create($name, $email, $password, superAdmin: (bool) $input->getOption('super-admin'));
        } catch (UniqueConstraintViolationException) {
            $io->error('An administrator already uses that email address.');

            return self::FAILURE;
        }

        $io->success('Administrator created.');

        return self::SUCCESS;
    }

    private function askPassword(string $prompt, InputInterface $input, OutputInterface $output): string
    {
        $question = (new Question($prompt))->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);

        return rtrim((string) (new QuestionHelper())->ask($input, $output, $question), "\r\n");
    }
}
