<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/users/passwords', name: 'admin_user_password')]
#[IsGranted('ROLE_ADMIN')]
final class UserPasswordController extends AbstractController
{
    private const MIN_LENGTH = 5;

    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
    ): Response {
        $users = $userRepository->findBy([], ['email' => 'ASC']);
        $selectedUserId = (int) $request->request->get('user_id', $request->query->get('user', 0));
        $mode = $request->request->get('mode') === 'manual' ? 'manual' : 'generate';
        $result = null;

        if ($request->isMethod('POST')) {
            $user = $selectedUserId > 0 ? $userRepository->find($selectedUserId) : null;
            $password = (string) $request->request->get('password', '');

            if (!$this->isCsrfTokenValid('admin_user_password', (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'The form has expired. Please try again.');
            } elseif ($user === null) {
                $this->addFlash('danger', 'Select a user.');
            } elseif ($mode === 'manual' && mb_strlen($password) < self::MIN_LENGTH) {
                $this->addFlash('danger', sprintf('The password must contain at least %d characters.', self::MIN_LENGTH));
            } elseif ($mode === 'manual' && $password !== (string) $request->request->get('password_confirm', '')) {
                $this->addFlash('danger', 'The passwords do not match.');
            } else {
                if ($mode === 'generate') {
                    $password = $this->generatePassword();
                }

                $hadPassword = (string) $user->getPassword() !== '';
                $user->setPassword($passwordHasher->hashPassword($user, $password));
                $em->flush();

                $this->addFlash('success', sprintf(
                    'Password %s for %s.',
                    $hadPassword ? 'reset' : 'created',
                    $user->getEmail()
                ));

                $result = ['email' => $user->getEmail(), 'password' => $mode === 'generate' ? $password : null];
            }
        }

        $response = $this->render('admin/user_password.html.twig', [
            'users' => $users,
            'selectedUserId' => $selectedUserId,
            'mode' => $mode,
            'minLength' => self::MIN_LENGTH,
            'result' => $result,
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function generatePassword(int $length = 12): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%*?';
        $max = strlen($alphabet) - 1;
        $password = '';

        for ($i = 0; $i < $length; ++$i) {
            $password .= $alphabet[random_int(0, $max)];
        }

        return $password;
    }
}
