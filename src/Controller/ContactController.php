<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\ContactType;
use App\Form\SponsorshipType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ContactController extends AbstractController
{
    public function __construct(
        private readonly MailerInterface $mailer,
        #[Autowire(service: 'limiter.contact_submission')]
        private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(env: 'CONTACT_FROM')]
        private readonly string $sender,
        #[Autowire(env: 'CONTACT_TO')]
        private readonly string $recipient,
    ) {
    }

    #[Route('/contact-us', name: 'app_contact', methods: ['GET', 'POST'])]
    #[Route('/send-message', name: 'legacy_contact_submit', methods: ['POST'])]
    #[Route('/donate', name: 'app_donate', defaults: ['sponsorship' => true], methods: ['GET', 'POST'])]
    public function __invoke(Request $request, bool $sponsorship = false): Response
    {
        $route = $sponsorship ? 'app_donate' : 'app_contact';
        $form = $this->createForm($sponsorship ? SponsorshipType::class : ContactType::class, options: ['action' => $this->generateUrl($route)]);
        $form->handleRequest($request);
        $status = Response::HTTP_OK;

        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $this->limiter->create($request->getClientIp() ?? 'unknown')->consume();
            if (!$limit->isAccepted()) {
                $form->addError(new FormError('Too many submissions. Please wait and try again.'));
                $status = Response::HTTP_TOO_MANY_REQUESTS;
            } elseif ('' !== trim((string) $form->get('website')->getData())) {
                $form->addError(new FormError('The message could not be sent.'));
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            } else {
                $details = $sponsorship ? \sprintf(
                    "Phone or WhatsApp: %s\nStudents: %s\nLength of support: %s",
                    (string) $form->get('phone')->getData(),
                    (string) $form->get('students')->getData(),
                    (string) $form->get('duration')->getData(),
                ) : 'Subject: '.(string) $form->get('subject')->getData();

                $message = (new Email())
                    ->from($this->sender)
                    ->to($this->recipient)
                    ->replyTo((string) $form->get('email')->getData())
                    ->subject($sponsorship ? 'Education sponsorship inquiry' : 'Message from the TRIP website')
                    ->text(\sprintf(
                        "Name: %s\n%s\n\n%s",
                        (string) $form->get('name')->getData(),
                        $details,
                        (string) $form->get('message')->getData(),
                    ));

                try {
                    $this->mailer->send($message);
                    $this->addFlash('success', $sponsorship
                        ? 'Your sponsorship request was sent. Thank you for supporting education with TRIP.'
                        : 'Your message was sent. Thank you for contacting TRIP.');

                    return $this->redirectToRoute($route, status: Response::HTTP_SEE_OTHER);
                } catch (TransportExceptionInterface) {
                    $form->addError(new FormError('The message could not be sent. Please try again later or email us directly.'));
                    $status = Response::HTTP_SERVICE_UNAVAILABLE;
                }
            }
        }

        $response = new Response(status: $status);
        if (Response::HTTP_TOO_MANY_REQUESTS === $status) {
            $response->headers->set('Retry-After', '900');
        }

        return $this->render($sponsorship ? 'page/donate.html.twig' : 'page/contact.html.twig', ['form' => $form], $response);
    }
}
