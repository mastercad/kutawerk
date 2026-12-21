<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class EditorPasswordReset
{
    public function __construct(
        private UserRepository $users,
        private Connection $connection,
        private UserPasswordHasherInterface $hasher,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
        #[Autowire('%env(DEFAULT_URI)%')] private string $siteUrl,
        #[Autowire('%env(MAILER_FROM)%')] private string $from,
    ) {
    }

    public function request(string $email): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower($email)]);
        $now = new \DateTimeImmutable();
        if ($user === null || $user->getPassword() === null || !$user->hasAccessAt($now)) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $hash = $this->tokenHash($user, $token);
        $reserved = $this->connection->executeStatement(
            'UPDATE users SET password_reset_hash = :hash, password_reset_expires_at = :expires
             WHERE id = :id AND email = :email AND password = :password
             AND (password_reset_hash IS NULL OR password_reset_expires_at <= :now)',
            [
                'hash' => $hash,
                'expires' => $now->modify('+30 minutes'),
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'password' => $user->getPassword(),
                'now' => $now,
            ],
            ['expires' => Types::DATETIME_IMMUTABLE, 'now' => Types::DATETIME_IMMUTABLE],
        );
        if ($reserved !== 1) {
            return;
        }

        $url = rtrim($this->siteUrl, '/').$this->urls->generate('editor_password_reset_link', [
            'id' => $user->getId(),
            'token' => $token,
        ], UrlGeneratorInterface::ABSOLUTE_PATH);

        try {
            $this->send($user, 'KuTaWerk – Passwort zurücksetzen',
                "Über diesen Link kannst du ein neues Passwort für den KuTaWerk-Editor setzen. Der Link ist 30 Minuten gültig.\n\n"
                .$url."\n\nWenn du kein neues Passwort angefordert hast, kannst du diese Nachricht ignorieren.");
        } catch (TransportExceptionInterface) {
            $this->connection->executeStatement(
                'UPDATE users SET password_reset_hash = NULL, password_reset_expires_at = NULL
                 WHERE id = :id AND password_reset_hash = :hash',
                ['id' => $user->getId(), 'hash' => $hash],
            );
            $this->logger->error('Die E-Mail zum Zurücksetzen des Editor-Passworts konnte nicht versendet werden.');
        }
    }

    public function findUser(int $id, string $token): ?User
    {
        $user = $this->users->find($id);
        $now = new \DateTimeImmutable();
        $expiresAt = $user?->getPasswordResetExpiresAt();
        if ($user === null || !$user->hasAccessAt($now) || $expiresAt === null || $expiresAt <= $now
            || !hash_equals($user->getPasswordResetHash() ?? '', $this->tokenHash($user, $token))) {
            return null;
        }

        return $user;
    }

    public function reset(User $user, string $token, string $password): bool
    {
        $newPassword = $this->hasher->hashPassword($user, $password);
        $now = new \DateTimeImmutable();
        return 1 === $this->connection->executeStatement(
            'UPDATE users SET password = :newPassword, password_reset_hash = NULL, password_reset_expires_at = NULL
             WHERE id = :id AND email = :email AND password = :password AND password_reset_hash = :hash
             AND password_reset_expires_at > :now AND active = 1
             AND (access_from IS NULL OR access_from <= :now) AND (access_until IS NULL OR access_until >= :now)',
            [
                'newPassword' => $newPassword,
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'password' => $user->getPassword(),
                'hash' => $this->tokenHash($user, $token),
                'now' => $now,
            ],
            ['now' => Types::DATETIME_IMMUTABLE],
        );
    }

    public function notify(User $user): void
    {
        try {
            $this->send($user, 'KuTaWerk – Passwort geändert',
                'Das Passwort für deinen KuTaWerk-Editor wurde geändert. Wenn du das Passwort nicht selbst geändert hast, wende dich bitte an die Administration.');
        } catch (TransportExceptionInterface) {
            $this->logger->error('Die Bestätigung über das geänderte Editor-Passwort konnte nicht versendet werden.');
        }
    }

    private function send(User $user, string $subject, string $message): void
    {
        $this->mailer->send((new Email())->from($this->from)->to($user->getUserIdentifier())->subject($subject)->text($message));
    }

    private function tokenHash(User $user, string $token): string
    {
        return hash('sha256', $token."\0".$user->getEmail()."\0".$user->getPassword());
    }
}
