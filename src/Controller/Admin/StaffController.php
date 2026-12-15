<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\StaffMember;
use App\Entity\StaffPosition;
use App\Form\StaffType;
use App\Media\ImageStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/staff')]
final class StaffController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entities, private readonly ImageStorage $images)
    {
    }

    #[Route('', name: 'admin_staff', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/staff/index.html.twig', [
            'staff' => $this->entities->getRepository(StaffMember::class)->findBy([], ['lastName' => 'ASC', 'firstName' => 'ASC']),
            'positions' => $this->entities->getRepository(StaffPosition::class)->findBy([], ['title' => 'ASC']),
        ]);
    }

    #[Route('/positions/new', name: 'admin_position_new', methods: ['GET', 'POST'])]
    #[Route('/positions/{id}/edit', name: 'admin_position_edit', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET', 'POST'])]
    public function position(Request $request, ?int $id = null): Response
    {
        $position = null === $id ? new StaffPosition() : $this->entities->find(StaffPosition::class, $id);
        if (null === $position) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(StaffType::class, [
            'title' => $position->title ?? '',
            'maxHeadcount' => $position->maxHeadcount ?? 1,
        ], ['position_form' => true])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $position->title = (string) $form->get('title')->getData();
            $position->maxHeadcount = (int) $form->get('maxHeadcount')->getData();
            $this->entities->persist($position);
            $this->entities->flush();

            return $this->saved();
        }

        return $this->render('admin/staff/edit.html.twig', ['form' => $form, 'heading' => null === $id ? 'Add a position' : 'Edit position']);
    }

    #[Route('/new', name: 'admin_staff_new', methods: ['GET', 'POST'])]
    #[Route('/{id}/edit', name: 'admin_staff_edit', requirements: ['id' => '[1-9][0-9]{0,9}'], methods: ['GET', 'POST'])]
    public function member(Request $request, ?int $id = null): Response
    {
        $person = null === $id ? new StaffMember() : $this->entities->find(StaffMember::class, $id);
        if (null === $person) {
            throw $this->createNotFoundException();
        }

        $form = $this->createForm(StaffType::class, [
            'firstName' => $person->firstName ?? '',
            'lastName' => $person->lastName ?? '',
            'position' => $person->position ?? null,
            'bio' => $person->bio ?? '',
            'status' => $person->status ?? 'active',
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $position = $form->get('position')->getData();
            if (!$position instanceof StaffPosition) {
                throw new \LogicException('Staff position validation did not resolve a position.');
            }

            $upload = $form->get('photo')->getData();
            try {
                $this->images->saveWithUpload($upload instanceof UploadedFile ? $upload : null, function (?string $image) use ($person, $position, $form): void {
                    $person->firstName = (string) $form->get('firstName')->getData();
                    $person->lastName = (string) $form->get('lastName')->getData();
                    $person->position = $position;
                    $person->bio = (string) $form->get('bio')->getData();
                    $person->status = (string) $form->get('status')->getData();
                    $person->photo = $image ?? $person->photo;
                    $this->entities->persist($person);
                    $this->entities->flush();
                });

                return $this->saved();
            } catch (\InvalidArgumentException $exception) {
                $form->get('photo')->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/staff/edit.html.twig', ['form' => $form, 'heading' => null === $id ? 'Add a staff member' : 'Edit staff member']);
    }

    private function saved(): Response
    {
        $this->addFlash('success', 'Saved successfully.');

        return $this->redirectToRoute('admin_staff', status: Response::HTTP_SEE_OTHER);
    }
}
