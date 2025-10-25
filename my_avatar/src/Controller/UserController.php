<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Form\UserType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

class UserController extends AbstractController
{
    #[Route('/user/new', name: 'user_new')]
    public function new(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        $user = new User();
        $form = $this->createForm(UserType::class, $user);

        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Vérifier si l'email existe déjà
            $existingUser = $em->getRepository(User::class)->findOneBy(['email' => $user->getEmail()]);
            if ($existingUser) {
                $this->addFlash('danger', 'Cet email est déjà utilisé.');
                return $this->redirectToRoute('user_new'); // ← indispensable
            }

        else {
                // Hachage du mot de passe
                $hashedPassword = $passwordHasher->hashPassword($user, plainPassword: $user->getPassword());
                $user->setPassword($hashedPassword);

                // Gestion de l'image de profil
                $imageFile = $form->get('nom_photo_de_profil')->getData();
                if ($imageFile) {
                    $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
                    $newFilename = uniqid() . '.' . $imageFile->guessExtension();

                    try {
                        $imageFile->move(
                            $this->getParameter('uploads_directory'), // définir dans services.yaml
                            $newFilename
                        );
                        $user->setNomPhotoDeProfil($newFilename);
                    } catch (FileException $e) {
                        $this->addFlash('danger', 'Erreur lors de l\'upload de la photo de profil.');
                    }
                }

                // Persister et flush
                $em->persist($user);
                $em->flush();

                $this->addFlash('success', 'Utilisateur créé !');
                return $this->redirectToRoute('user_new');
            }
        }

        return $this->render('user/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }


#[Route('/user/edit', name: 'user_edit', methods: ['GET'])]
public function edit(
    Request $request,
    UserRepository $userRepository
): Response {
    $session = $request->getSession();
    $userId = $session->get('user_id');
    if (!$userId) {
        return $this->redirectToRoute('app_login');
    }

    $user = $userRepository->find($userId);
    if (!$user) {
        $this->addFlash('danger', 'Utilisateur non trouvé.');
        return $this->redirectToRoute('app_login');
    }

    $form = $this->createForm(UserType::class, $user);

    return $this->render('user/edit.html.twig', [
        'form' => $form->createView(),
        'user' => $user,
    ]);
}

#[Route('/user/edit', name: 'user_edit_post', methods: ['POST'])]
public function editPost(
    Request $request,
    UserRepository $userRepository,
    EntityManagerInterface $em,
    UserPasswordHasherInterface $passwordHasher
): Response {
    $session = $request->getSession();
    $userId = $session->get('user_id');
    if (!$userId) {
        return $this->redirectToRoute('app_login');
    }

    $user = $userRepository->find($userId);
    if (!$user) {
        $this->addFlash('danger', 'Utilisateur non trouvé.');
        return $this->redirectToRoute('app_login');
    }

    $form = $this->createForm(UserType::class, $user);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        $result = $this->verificationEdit($form, $user, $em, $passwordHasher);
        if ($result === true) {
            $this->addFlash('success', 'Profil mis à jour !');
            return $this->redirectToRoute('app_home');
        } else {
            $this->addFlash('danger', $result);
            // Redirection vers la route GET pour afficher le formulaire avec le message d'erreur
            return $this->redirectToRoute('user_edit');
        }
    }

    // Si le formulaire n'est pas valide, redirige aussi vers GET
    return $this->redirectToRoute('user_edit');
}

private function verificationEdit($form, $user, $em, $passwordHasher)
{
    // Vérifier si l'email existe déjà (hors utilisateur actuel)
    $existingUser = $em->getRepository(\App\Entity\User::class)->findOneBy(['email' => $user->getEmail()]);
    if ($existingUser && $existingUser->getId() !== $user->getId()) {
        return 'Cet email est déjà utilisé.';
    }
    // Gestion du changement de mot de passe
    $currentPassword = $form->get('current_password')->getData();
    $newPassword = $form->get('new_password')->getData();
    $confirmNewPassword = $form->get('confirm_new_password')->getData();

    if ($currentPassword || $newPassword || $confirmNewPassword) {
        if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
            return 'Mot de passe actuel incorrect.';
        }
        if (!$newPassword || !$confirmNewPassword) {
            return 'Veuillez remplir les champs du nouveau mot de passe.';
        }
        if ($newPassword !== $confirmNewPassword) {
            return 'Les nouveaux mots de passe ne correspondent pas.';
        }
        $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
        $user->setPassword($hashedPassword);
    }

    // Gestion de l'image de profil
    $imageFile = $form->get('nom_photo_de_profil')->getData();
    if ($imageFile) {
        $newFilename = uniqid() . '.' . $imageFile->guessExtension();
        try {
            $imageFile->move(
                $this->getParameter('uploads_directory'),
                $newFilename
            );
            $user->setNomPhotoDeProfil($newFilename);
        } catch (\Symfony\Component\HttpFoundation\File\Exception\FileException $e) {
            return 'Erreur lors de l\'upload de la photo de profil.';
        }
    }

    $em->flush();
    return true;
}
}
