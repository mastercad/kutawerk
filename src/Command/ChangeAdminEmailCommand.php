<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:user:change-admin-email', description: 'Ändert die E-Mail-Adresse eines bestehenden Administrators.')]
final class ChangeAdminEmailCommand extends Command
{
    public function __construct(private UserRepository $users, private EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('previous-email', InputArgument::REQUIRED);
        $this->addArgument('new-email', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $previousEmail = mb_strtolower(trim((string) $input->getArgument('previous-email')));
        $newEmail = mb_strtolower(trim((string) $input->getArgument('new-email')));
        if (!filter_var($previousEmail, FILTER_VALIDATE_EMAIL) || !filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 180) {
            $output->writeln('<error>Ungültige E-Mail-Adresse.</error>');

            return self::INVALID;
        }

        $existing = $this->users->findOneBy(['email' => $newEmail]);
        if ($existing !== null) {
            if (in_array('ROLE_ADMIN', $existing->getRoles(), true) && $existing->hasAccessAt()) {
                $output->writeln('<info>Die neue E-Mail-Adresse gehört bereits zu einem aktiven Administrator.</info>');

                return self::SUCCESS;
            }

            $output->writeln('<error>Die neue E-Mail-Adresse ist bereits vergeben.</error>');

            return self::FAILURE;
        }

        $admin = $this->users->findOneBy(['email' => $previousEmail]);
        if ($admin === null || !in_array('ROLE_ADMIN', $admin->getRoles(), true) || !$admin->hasAccessAt()) {
            $output->writeln('<error>Unter der bisherigen E-Mail-Adresse wurde kein aktiver Administrator gefunden.</error>');

            return self::FAILURE;
        }

        $admin->setEmail($newEmail);
        $this->em->flush();
        $output->writeln('<info>Die E-Mail-Adresse des Administrators wurde geändert.</info>');

        return self::SUCCESS;
    }
}
