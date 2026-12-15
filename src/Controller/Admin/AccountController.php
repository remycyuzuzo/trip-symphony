<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AdminUser;
use App\Form\AccountPasswordType;
use App\Security\AdminAccounts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Constraints as Assert;

final class AccountController extends AbstractController
{
    public function __construct(
        private readonly AdminAccounts $accounts,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire(service: 'limiter.account_password')]
        private readonly RateLimiterFactoryInterface $passwordLimiter,
    ) {
    }

    #[Route('/admin/account', name: 'admin_account', methods: ['GET', 'POST'])]
    public function profile(#[CurrentUser] AdminUser $user, Request $request): Response
    {
        $form = $this->createFormBuilder(['name' => $user->fullName], ['csrf_token_id' => 'account-profile'])
            ->add('name', TextType::class, ['label' => 'Display name', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)]])
            ->getForm()->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $name = (string) $form->get('name')->getData();
            if (!$this->accounts->update($user, $user, static function () use ($user, $name): void {
                $user->fullName = $name;
            })) {
                throw new ConflictHttpException('Your account changed. Reload the page and try again.');
            }

            $this->addFlash('success', 'Display name updated.');

            return $this->redirectToRoute('admin_account', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/account/form.html.twig', [
            'heading' => 'My account', 'form' => $form, 'submit' => 'Save display name', 'profile' => true,
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/admin/account/password', name: 'admin_account_password', methods: ['GET', 'POST'])]
    public function password(#[CurrentUser] AdminUser $user, Request $request, Security $security): Response
    {
        $temporary = $user->requiresPasswordChange();
        $builder = $this->createFormBuilder(options: ['csrf_token_id' => 'account-password']);
        if (!$temporary) {
            $builder->add('current', PasswordType::class, [
                'label' => 'Current password',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 4096)],
            ]);
        }
        $form = $builder->add('password', AccountPasswordType::class)->getForm()->handleRequest($request);
        $response = new Response(headers: ['Cache-Control' => 'private, no-store']);

        if ($form->isSubmitted() && $form->isValid() && ($temporary || $this->verifyCurrentPassword($user, $form->get('current'), $response))) {
            $password = (string) $form->get('password')->getData();
            if ($this->hasher->isPasswordValid($user, $password)) {
                $form->get('password')->addError(new FormError('Choose a different password.'));
            } else {
                if (!$this->accounts->changePassword($user, $user, $password)) {
                    throw new ConflictHttpException('Your account changed. Sign in and try again.');
                }

                // The password form has already validated this request's CSRF token.
                $security->logout(false);

                return $this->redirectToRoute('admin_login', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/account/form.html.twig', [
            'heading' => $temporary ? 'Set your permanent password' : 'Change your password',
            'form' => $form,
            'submit' => 'Save password and sign out',
        ], $response);
    }

    private function verifyCurrentPassword(AdminUser $user, FormInterface $field, Response $response): bool
    {
        $limiter = $this->passwordLimiter->create($user->getUserIdentifier());
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            $field->addError(new FormError('Too many attempts. Wait before trying again.'));
            $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return false;
        }

        if (!$this->hasher->isPasswordValid($user, (string) $field->getData())) {
            $field->addError(new FormError('The current password is incorrect.'));

            return false;
        }

        $limiter->reset();

        return true;
    }
}
