<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AdminUser;
use App\Form\AccountPasswordType;
use App\Repository\AdminUserRepository;
use App\Security\AdminAccounts;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/admin/users')]
#[IsGranted('ROLE_SUPER_ADMIN')]
final class UserManagementController extends AbstractController
{
    public function __construct(private readonly AdminUserRepository $users, private readonly AdminAccounts $accounts)
    {
    }

    #[Route('', name: 'admin_users', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/users/index.html.twig', [
            'users' => $this->users->findBy([], ['fullName' => 'ASC', 'id' => 'ASC']),
        ], $this->privateResponse());
    }

    #[Route('/new', name: 'admin_user_new', methods: ['GET', 'POST'])]
    public function create(#[CurrentUser] AdminUser $actor, Request $request): Response
    {
        $form = $this->passwordForm('create-administrator')
            ->add('name', TextType::class, ['label' => 'Display name', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)], 'priority' => 30])
            ->add('email', EmailType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180, countUnit: Assert\Length::COUNT_BYTES)], 'priority' => 20])
            ->add('superAdmin', CheckboxType::class, ['label' => 'Super administrator', 'required' => false, 'priority' => 10])
            ->getForm()->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = mb_strtolower((string) $form->get('email')->getData());
            try {
                $user = $this->accounts->create(
                    (string) $form->get('name')->getData(),
                    $email,
                    (string) $form->get('password')->getData(),
                    (bool) $form->get('superAdmin')->getData(),
                    (bool) $form->get('temporary')->getData(),
                    $actor,
                );
                if (null === $user) {
                    throw $this->accountChanged();
                }

                return $this->saved('Account created.');
            } catch (UniqueConstraintViolationException) {
                $form->get('email')->addError(new FormError('An account already uses this email address.'));
            }
        }

        return $this->render('admin/account/form.html.twig', [
            'heading' => 'Create a user', 'form' => $form, 'submit' => 'Create account', 'userManagement' => true,
        ], $this->privateResponse());
    }

    #[Route('/{id}', name: 'admin_user_manage', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET', 'POST'])]
    public function manage(int $id, #[CurrentUser] AdminUser $actor, Request $request, UserPasswordHasherInterface $hasher): Response
    {
        $user = $this->otherUser($id, $actor);
        $form = $this->passwordForm('reset-password-'.$id)->getForm()->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $password = (string) $form->get('password')->getData();
            if ($hasher->isPasswordValid($user, $password)) {
                $form->get('password')->addError(new FormError('Choose a different password.'));
            } else {
                if (!$this->accounts->changePassword($actor, $user, $password, (bool) $form->get('temporary')->getData())) {
                    throw $this->accountChanged();
                }

                return $this->saved('Password changed and existing sessions revoked.');
            }
        }

        return $this->render('admin/users/manage.html.twig', [
            'user' => $user, 'form' => $form,
        ], $this->privateResponse());
    }

    #[Route('/{id}/{action}', name: 'admin_user_action', requirements: ['id' => '[1-9][0-9]{0,9}', 'action' => 'revoke|enable|disable|promote|demote'], methods: ['POST'])]
    public function update(int $id, string $action, #[CurrentUser] AdminUser $actor, Request $request): Response
    {
        $user = $this->otherUser($id, $actor);
        if (!$this->isCsrfTokenValid('administrator-'.$id.'-'.$action, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid request token.');
        }

        $apply = match ($action) {
            'enable' => static fn () => $user->setActive(true),
            'disable' => static fn () => $user->setActive(false),
            'promote' => static fn () => $user->setSuperAdmin(true),
            'demote' => static fn () => $user->setSuperAdmin(false),
            'revoke' => $user->revokeSessions(...),
            default => throw $this->createNotFoundException(),
        };
        if (!$this->accounts->update($actor, $user, $apply)) {
            throw $this->accountChanged();
        }

        return $this->saved(match ($action) {
            'enable' => 'Account enabled.',
            'disable' => 'Account disabled and existing sessions revoked.',
            'promote', 'demote' => 'Role updated and existing sessions revoked.',
            default => 'Existing sessions revoked.',
        });
    }

    private function otherUser(int $id, AdminUser $actor): AdminUser
    {
        $user = $this->users->find($id);
        if (null === $user || !$user->hasLogin()) {
            throw $this->createNotFoundException();
        }
        if ($actor->id === $id) {
            throw $this->createAccessDeniedException('Use My account to update your own profile.');
        }

        return $user;
    }

    private function passwordForm(string $tokenId): FormBuilderInterface
    {
        return $this->createFormBuilder(['temporary' => true], ['csrf_token_id' => $tokenId])
            ->add('password', AccountPasswordType::class)
            ->add('temporary', CheckboxType::class, [
                'label' => 'One-time password', 'required' => false,
                'help' => 'Expires after 24 hours. The user must choose a permanent password after signing in.',
            ]);
    }

    private function saved(string $message): Response
    {
        $this->addFlash('success', $message);

        return $this->redirectToRoute('admin_users', status: Response::HTTP_SEE_OTHER);
    }

    private function accountChanged(): ConflictHttpException
    {
        return new ConflictHttpException('An account changed. Reload the page and try again.');
    }

    private function privateResponse(): Response
    {
        return new Response(headers: ['Cache-Control' => 'private, no-store']);
    }
}
