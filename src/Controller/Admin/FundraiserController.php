<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Content\FundraiserFormDefinition;
use App\Content\RichTextSanitizer;
use App\Entity\Fundraiser;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/admin/fundraisers')]
final class FundraiserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly RichTextSanitizer $sanitizer,
        private readonly FundraiserFormDefinition $definitions,
    ) {
    }

    #[Route('', name: 'admin_fundraiser_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/fundraiser/index.html.twig', [
            'fundraisers' => $this->entities->getRepository(Fundraiser::class)->findBy([], ['id' => 'DESC']),
        ]);
    }

    #[Route('/new', name: 'admin_fundraiser_new', methods: ['GET', 'POST'])]
    #[Route('/{id}/edit', name: 'admin_fundraiser_edit', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET', 'POST'])]
    public function edit(Request $request, ?int $id = null): Response
    {
        $item = null === $id ? new Fundraiser() : $this->find($id);
        $builder = $this->createFormBuilder([
            'title' => $item->title,
            'body' => $this->sanitizer->forEditing($item->body, fundraiser: true),
            'language' => $item->language,
        ])
            ->add('title', TextType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)]])
            ->add('body', TextareaType::class, [
                'label' => 'Fundraiser body',
                'attr' => ['rows' => 14],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 500000)],
            ])
            ->add('language', ChoiceType::class, ['choices' => ['English' => 'en', 'Français' => 'fr']]);
        if (!$item->published) {
            $builder->add('saveDraft', SubmitType::class, ['label' => 'Save draft']);
        }
        $form = $builder->add('publish', SubmitType::class, ['label' => $item->published ? 'Publish changes' : 'Publish'])->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $publish = $form->get('publish');
            $published = $item->published || ($publish instanceof SubmitButton && $publish->isClicked());
            $body = (string) $form->get('body')->getData();
            $body = $this->sanitizer->sanitize($body === strip_tags($body)
                ? nl2br(htmlspecialchars($body, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'), false)
                : $body, fundraiser: true);

            try {
                if ('' === trim($body)) {
                    throw new \InvalidArgumentException('Enter content that can be displayed on the site.');
                }
                if (null === $this->definitions->read($body) && $published) {
                    throw new \InvalidArgumentException('Insert a form before publishing the fundraiser.');
                }

                $item->title = (string) $form->get('title')->getData();
                $item->body = $body;
                $item->language = (string) $form->get('language')->getData();
                $item->published = $published;
                if (null === $id) {
                    $base = rtrim(substr((new AsciiSlugger('en'))->slug($item->title)->lower()->toString(), 0, 150), '-') ?: 'fundraiser';
                    $item->slug = null === $this->entities->getRepository(Fundraiser::class)->findOneBy(['slug' => $base])
                        ? $base : $base.'-'.bin2hex(random_bytes(4));
                }
                $this->entities->persist($item);
                $this->entities->flush();
                $this->addFlash('success', $published ? 'Fundraiser published.' : 'Draft saved.');

                return $this->redirectToRoute('admin_fundraiser_edit', ['id' => $item->id], Response::HTTP_SEE_OTHER);
            } catch (\InvalidArgumentException $error) {
                $form->get('body')->addError(new FormError($error->getMessage()));
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError('That fundraiser URL is already in use. Please try again.'));
            }
        }

        return $this->render('admin/editorial/edit.html.twig', ['form' => $form, 'kind' => 'fundraisers', 'item' => $item]);
    }

    #[Route('/{id}/delete', name: 'admin_fundraiser_delete', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        if (!$this->isCsrfTokenValid('delete-fundraiser-'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $this->entities->remove($this->find($id));
        $this->entities->flush();
        $this->addFlash('success', 'Fundraiser deleted.');

        return $this->redirectToRoute('admin_fundraiser_index', status: Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): Fundraiser
    {
        return $this->entities->find(Fundraiser::class, $id) ?? throw $this->createNotFoundException();
    }
}
