<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\FileType;

class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('email', EmailType::class)
            ->add('bio', TextareaType::class, ['required' => false])
            ->add('linkedin', TextType::class, ['required' => false])
            ->add('github', TextType::class, ['required' => false])
            ->add('discord', TextType::class, ['required' => false])
            ->add('rib', TextType::class, ['required' => false])
            ->add('num_ss', TextType::class, ['required' => false])
            ->add('password', PasswordType::class, [
                'label' => 'Mot de passe',
                'mapped' => true,
            ]);
//            ->add('image', FileType::class, [
//                'label' => 'Photo de profil',
//                'mapped' => false,
//                'required' => false,
//            ]);
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
