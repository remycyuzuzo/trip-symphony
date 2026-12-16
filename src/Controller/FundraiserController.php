<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\FundraiserFormDefinition;
use App\Content\RichTextSanitizer;
use App\Entity\Fundraiser;
use App\Form\FundraiserSubmissionType;
use App\Media\ImageStorage;
use App\Media\InlineImages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** @phpstan-import-type Field from FundraiserFormDefinition */
final class FundraiserController extends AbstractController
{
    private const string LEGACY_SLUG = 'noel-2026-obo';

    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly RichTextSanitizer $sanitizer,
        private readonly FundraiserFormDefinition $definitions,
        private readonly InlineImages $images,
        private readonly MailerInterface $mailer,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        #[Autowire(service: 'limiter.contact_submission')]
        private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(env: 'FUNDRAISER_FROM')]
        private readonly string $sender,
        #[Autowire(env: 'FUNDRAISER_TO')]
        private readonly string $recipient,
    ) {
    }

    #[Route('/fundraising', name: 'app_donor_campaign', defaults: ['slug' => self::LEGACY_SLUG], methods: ['GET', 'POST'])]
    #[Route('/fundraising/{slug}', name: 'app_fundraiser', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET', 'POST'])]
    public function show(Request $request, string $slug): Response
    {
        return $this->page($request, $this->published($slug));
    }

    #[Route('/fundraisal.php', name: 'legacy_fundraiser', methods: ['GET'])]
    public function legacy(): Response
    {
        return $this->redirectToRoute('app_fundraiser', ['slug' => $this->published(self::LEGACY_SLUG)->slug], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/admin/fundraisers/{id}/preview', name: 'admin_fundraiser_preview', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET'])]
    public function preview(Request $request, int $id): Response
    {
        $fundraiser = $this->entities->find(Fundraiser::class, $id) ?? throw $this->createNotFoundException();

        return $this->page($request, $fundraiser, true);
    }

    #[Route('/fundraising/{slug}/media/{name}', name: 'app_fundraiser_media', requirements: ['slug' => '[a-z0-9-]+', 'name' => ImageStorage::NAME_PATTERN], methods: ['GET'])]
    public function media(string $slug, string $name): BinaryFileResponse
    {
        if (!$this->images->contains($this->published($slug)->body, $name)) {
            throw $this->createNotFoundException();
        }

        return $this->images->response($name) ?? throw $this->createNotFoundException();
    }

    private function published(string $slug): Fundraiser
    {
        return $this->entities->getRepository(Fundraiser::class)->findOneBy(['slug' => $slug, 'published' => true])
            ?? throw $this->createNotFoundException();
    }

    private function page(Request $request, Fundraiser $fundraiser, bool $preview = false): Response
    {
        $html = $this->sanitizer->forDisplay($fundraiser->body, fundraiser: true);
        $definition = $this->definitions->read($html);
        $french = 'fr' === $fundraiser->language;
        $flash = 'fundraiser_success_'.$fundraiser->id;
        $response = new Response();

        if (!$preview) {
            $html = $this->images->publicHtml($html, 'app_fundraiser_media', ['slug' => $fundraiser->slug]);
        }

        if (null !== $definition) {
            $route = 'app_donor_campaign' === $request->attributes->get('_route') ? 'app_donor_campaign' : 'app_fundraiser';
            $formUrl = $this->generateUrl($route, 'app_fundraiser' === $route ? ['slug' => $fundraiser->slug] : []).'#fiche-donateur';
            $tokenId = 'fundraiser_'.$fundraiser->id;
            $form = $this->createForm(FundraiserSubmissionType::class, options: [
                'action' => $formUrl,
                'fields' => $definition['fields'],
                'language' => $fundraiser->language,
                'csrf_protection' => !$preview,
                'csrf_token_id' => $tokenId,
                'csrf_message' => $french ? 'Le formulaire a expiré. Veuillez réessayer.' : 'The form expired. Please try again.',
            ]);

            if (!$preview) {
                $form->handleRequest($request);
            }
            if ($form->isSubmitted()) {
                $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
                if ($form->isValid()) {
                    $limit = $this->limiter->create($request->getClientIp() ?? 'unknown')->consume();
                    if (!$limit->isAccepted()) {
                        $form->addError(new FormError($french ? 'Veuillez patienter avant de réessayer.' : 'Please wait before trying again.'));
                        $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
                        $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));
                    } elseif ('' !== trim((string) $form->get('website')->getData())) {
                        $form->addError(new FormError($french ? 'La fiche n’a pas pu être envoyée. Veuillez réessayer.' : 'The form could not be sent. Please try again.'));
                    } else {
                        try {
                            $this->mailer->send($this->message($fundraiser, $form, $definition['fields']));
                            $this->csrfTokens->removeToken($tokenId);
                            $this->addFlash($flash, $french ? 'Merci. Votre fiche a bien été envoyée.' : 'Thank you. Your form has been sent.');

                            return $this->redirect($formUrl, Response::HTTP_SEE_OTHER);
                        } catch (TransportExceptionInterface) {
                            $form->addError(new FormError($french ? 'La fiche n’a pas pu être envoyée. Veuillez réessayer plus tard.' : 'The form could not be sent. Please try again later.'));
                            $response->setStatusCode(Response::HTTP_SERVICE_UNAVAILABLE);
                        }
                    }
                }
            }

            $html = $this->definitions->embed($html, $this->renderView('page/_fundraiser_form.html.twig', [
                'form' => $form->createView(),
                'definition' => $definition,
                'preview' => $preview,
                'flash' => $flash,
                'french' => $french,
            ]));
        }

        return $this->render('page/fundraiser.html.twig', ['fundraiser' => $fundraiser, 'content' => $html, 'preview' => $preview], $response);
    }

    /**
     * Builds the staff notification: an HTML summary grouped under the form's headings, with the same answers as plain text.
     *
     * @param list<Field> $fields
     */
    private function message(Fundraiser $fundraiser, FormInterface $form, array $fields): TemplatedEmail
    {
        $french = 'fr' === $fundraiser->language;
        $message = (new TemplatedEmail())->from($this->sender)->to($this->recipient);
        $hasReplyTo = false;
        $lines = [$fundraiser->title];
        $sections = [['heading' => null, 'answers' => []]];
        foreach ($fields as $field) {
            if ('heading' === $field['type']) {
                $lines[] = "\n".$field['label'];
                $sections[] = ['heading' => $field['label'], 'answers' => []];
            }
            if (\in_array($field['type'], FundraiserFormDefinition::DISPLAY_ONLY, true)) {
                continue;
            }

            $value = $form->get($field['id'])->getData();
            $answer = trim(\is_array($value) ? implode(' / ', $value) : (string) $value);
            if (!$hasReplyTo && 'email' === $field['type'] && '' !== $answer) {
                $message->replyTo($answer);
                $hasReplyTo = true;
            }
            if ('' !== $answer && '' !== $field['unit']) {
                $answer .= ' '.$field['unit'];
            }

            $label = $field['label'];
            $lines[] = $label.(str_ends_with($label, ':') || str_ends_with($label, ',') ? ' ' : ' : ').$answer;
            $sections[array_key_last($sections)]['answers'][] = [
                'label' => rtrim($label, " \t:,"),
                'answer' => $answer,
                'long' => 'textarea' === $field['type'],
            ];
        }
        if (null !== $fundraiser->emailFooter) {
            $lines[] = "\n".$fundraiser->emailFooter;
        }

        $submittedAt = new \DateTimeImmutable('now', new \DateTimeZone('Africa/Kigali'));
        $donor = $this->donorName($sections);

        return $message
            ->subject(($french ? 'Nouvelle fiche donateur' : 'New donor form').' – '.$fundraiser->title.(null !== $donor ? ' – '.$donor : ''))
            ->text(implode("\n", $lines))
            ->htmlTemplate('emails/fundraiser_submission.html.twig')
            ->context([
                'fundraiser_title' => $fundraiser->title,
                'french' => $french,
                'sections' => array_values(array_filter($sections, static fn (array $section): bool => [] !== $section['answers'])),
                'submitted_at' => $submittedAt->format('d/m/Y H:i'),
                'page_url' => $this->generateUrl('app_fundraiser', ['slug' => $fundraiser->slug], UrlGeneratorInterface::ABSOLUTE_URL),
                'footer' => $fundraiser->emailFooter,
            ]);
    }

    /**
     * Uses the first answered name field, if any, so staff can tell submissions apart in their inbox.
     *
     * @param list<array{heading: ?string, answers: list<array{label: string, answer: string, long: bool}>}> $sections
     */
    private function donorName(array $sections): ?string
    {
        foreach ($sections as $section) {
            foreach ($section['answers'] as $item) {
                if ('' !== $item['answer'] && preg_match('/\b(nom|name)\b/iu', $item['label'])) {
                    return mb_substr(preg_replace('/\s+/u', ' ', $item['answer']) ?? '', 0, 80);
                }
            }
        }

        return null;
    }
}
