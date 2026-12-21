<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\EditorPasswordReset;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[Route('/editor/password-reset', name: 'editor_password_reset_')]
final class EditorPasswordResetController extends AbstractController
{
    private const SESSION_KEY = 'editor_password_reset';

    #[Route('', name: 'request', methods: ['GET', 'POST'])]
    public function request(Request $request, EditorPasswordReset $reset, EventDispatcherInterface $events): Response
    {
        $email = '';
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('editor-password-reset-request', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $email = trim($request->request->getString('email'));
            if (strlen($email) <= 180 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                // PHP-FPM sends the same response before any account lookup or SMTP call.
                $events->addListener(KernelEvents::TERMINATE, static fn () => $reset->request($email));
                $this->addFlash('password_reset_requested', 'Wenn zu dieser E-Mail-Adresse ein aktiver Editor-Zugang besteht, erhältst du einen Link zum Zurücksetzen. Prüfe auch deinen Spam-Ordner.');

                return $this->protect($this->redirectToRoute('editor_password_reset_request', status: Response::HTTP_SEE_OTHER));
            }
            $error = 'Bitte gib eine gültige E-Mail-Adresse ein.';
        }

        return $this->protect($this->render('admin/password-reset-request.html.twig', ['email' => $email, 'error' => $error]));
    }

    #[Route('/{id}/{token}', name: 'link', requirements: ['id' => '[1-9][0-9]{0,9}', 'token' => '[a-f0-9]{64}'], methods: ['GET'])]
    public function link(int $id, string $token, Request $request): Response
    {
        $request->getSession()->set(self::SESSION_KEY, ['id' => $id, 'token' => $token]);

        return $this->protect($this->redirectToRoute('editor_password_reset_new'));
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function setPassword(Request $request, EditorPasswordReset $reset, EventDispatcherInterface $events, TokenStorageInterface $tokenStorage): Response
    {
        $session = $request->getSession();
        $link = $session->get(self::SESSION_KEY);
        $user = $link === null ? null : $reset->findUser($link['id'], $link['token']);
        $error = null;

        if ($user !== null && $request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('editor-password-reset-'.$link['token'], $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $password = $request->request->getString('password');
            if (strlen($password) < 12 || $password !== $request->request->getString('password_repeat')) {
                $error = 'Die Passwörter müssen übereinstimmen und mindestens 12 Zeichen lang sein.';
            } elseif ($reset->reset($user, $link['token'], $password)) {
                $tokenStorage->setToken(null);
                $session->invalidate();
                $events->addListener(KernelEvents::TERMINATE, static fn () => $reset->notify($user));
                $this->addFlash('success', 'Dein Passwort wurde geändert. Du kannst dich jetzt anmelden.');

                return $this->protect($this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER));
            } else {
                $user = null;
            }
        }

        if ($user === null) {
            $session->remove(self::SESSION_KEY);
        }

        return $this->protect($this->render('admin/password-reset-new.html.twig', [
            'valid' => $user !== null,
            'csrf_id' => 'editor-password-reset-'.($link['token'] ?? ''),
            'error' => $error,
        ]));
    }

    private function protect(Response $response): Response
    {
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
