<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserRepository;
use App\Service\UserRoleService;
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

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            // Vérifier si l'email existe déjà
            $existingUserEmail = $em->getRepository(User::class)->findOneBy(['email' => $user->getEmail()]);
            $existingUserLogin = $em->getRepository(User::class)->findOneBy(['login' => $user->getLogin()]);
            if ($existingUserEmail) {
                $this->addFlash('danger', 'Cet email est déjà utilisé.');
                return $this->redirectToRoute('user_new'); // ← indispensable
            } else if ($existingUserLogin) {
                $this->addFlash('danger', 'Ce login est déjà utilisé.');
                return $this->redirectToRoute('user_new'); // ← indispensable
            } else {
                // Hachage du mot de passe
                $hashedPassword = $passwordHasher->hashPassword($user, $user->getPassword());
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
                    return $this->redirectToRoute('app_home');
                }
        }

        return $this->render('user/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/user/delete/{id}', name: 'user_delete', methods: ['POST'])]
    public function delete(Request $request, User $userTarget, EntityManagerInterface $entityManager, UserRepository $userRepository, UserRoleService $userRoleService): Response
    {
        $session = $request->getSession();
        $userID = $session->get('user_id');
        $user = $userRepository->find($userID);
        if (
            !$user ||
            (
                !$userRoleService->hasRole($userID, "ROLE_ADMIN") &&
                $user->getId() !== $userTarget->getId()
            )
        ) {
            $this->addFlash('danger', 'Accès refusé. Vous ne pouvez pas supprimer cet utilisateur.');
            return $this->redirectToRoute('app_admin');
        }


        $entityManager->remove($userTarget);
        $entityManager->flush();

        $this->addFlash('success', 'Utilisateur supprimé avec succès.');

        return $this->redirectToRoute('app_admin');
    }

    #[Route('/toggle-hidden', name: 'toggle_hidden')]
    public function toggleHidden(Request $request, EntityManagerInterface $entityManager, UserRepository $userRepository): Response
    {
        $session = $request->getSession();
        $userId = $session->get('user_id');

        if (!$userId) {
            $this->addFlash('danger', 'Vous devez être connecté.');
            return $this->redirectToRoute('app_login');
        }

        $user = $userRepository->find($userId);
        if (!$user) {
            $this->addFlash('danger', 'Utilisateur non trouvé.');
            return $this->redirectToRoute('app_home');
        }

        $roles = $user->getRoles();

        if (in_array('ROLE_HIDDEN', $roles)) {
            // Retirer le rôle
            $roles = array_diff($roles, ['ROLE_HIDDEN']);
            $this->addFlash('success', 'Vous êtes maintenant en mode public.');
        } else {
            // Ajouter le rôle
            $roles[] = 'ROLE_HIDDEN';
            $this->addFlash('success', 'Vous êtes maintenant en mode privé.');
        }

        $user->setRoles($roles);
        $entityManager->flush();

        return $this->redirectToRoute('app_home');
    }

    #[Route('/user/edit', name: 'user_edit')]
    public function edit(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher,
        UserRepository $userRepository
    ): Response {
        $session = $request->getSession();
        $userId = $session->get('user_id');
        $user = $userRepository->find($userId);
        $form = $this->createForm(UserType::class, $user);

        $form->handleRequest($request);

        $hashedPassword = $passwordHasher->hashPassword($user, $form->get('password')->getData());

        if ($form->isSubmitted() && $form->isValid()) {
            // Vérifier si l'email existe déjà (hors utilisateur actuel)
            $existingUser = $em->getRepository(User::class)->findOneBy(['email' => $user->getEmail()]);
            if ($existingUser && $existingUser->getId() !== $user->getId()) {
                $this->addFlash('danger', 'Cet email est déjà utilisé.');
                return $this->redirectToRoute('user_edit');
            }
            $hashedPassword = $passwordHasher->hashPassword($user, $form->get('password')->getData());
            $oldHashedPassword = $passwordHasher->hashPassword($user, $user->getPassword());
            if(!$hashedPassword == $oldHashedPassword)
            {
                $this->addFlash('danger', 'Le mot de passe est incorrect.');
                return $this->redirectToRoute('user_edit');
            } else {
                // Récupérer les nouveaux mots de passe
                $newPassword = $request->request->get('new_password');
                $confirmPassword = $request->request->get('confirm_password');

                if ($newPassword || $confirmPassword) {
                    if (empty($newPassword) || empty($confirmPassword)) {
                        $this->addFlash('danger', 'Veuillez remplir les deux champs de mot de passe.');
                        return $this->redirectToRoute('user_edit');
                    }
                    if ($newPassword !== $confirmPassword) {
                        $this->addFlash('danger', 'Les mots de passe ne correspondent pas.');
                        return $this->redirectToRoute('user_edit');
                    }
                    // Mettre à jour le mot de passe
                    $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
                    $user->setPassword($hashedPassword);
                }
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
                } catch (FileException $e) {
                    $this->addFlash('danger', 'Erreur lors de l\'upload de la photo de profil.');
                }
            }

            $em->flush();

            $this->addFlash('success', 'Profil mis à jour !');
            return $this->redirectToRoute('app_home'); // ou vers la page profil
        }
        return $this->render('user/edit.html.twig', [
            'form' => $form->createView(),
            'user' => $user, // Ajout de l'utilisateur connecté au template
        ]);
    }
}
