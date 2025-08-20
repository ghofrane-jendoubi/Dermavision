<?php
// src/Form/OnlineVisitType.php

namespace App\Form;

use App\Entity\OnlineVisit;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class OnlineVisitType extends AbstractType
{
    private UserRepository $userRepository;

    public function __construct(UserRepository $userRepository)
    {
        $this->userRepository = $userRepository;
    }

   public function buildForm(FormBuilderInterface $builder, array $options)
{
    $doctor = $options['doctor'];

    $builder
        ->add('scheduledAt', DateTimeType::class, [
            'label' => false,
            'widget' => 'single_text',
            'html5' => false,
            'required' => true,
            'attr' => [
                'class' => 'hidden'
            ]
        ])
        ->add('subject', TextType::class, [
            'label' => 'Sujet de la Consultation'
        ])
        ->add('note', TextareaType::class, [
            'label' => 'Notes Additionnelles',
            'required' => false
        ])
        ->add('meetingLink', UrlType::class, [
            'label' => 'Lien de Visioconférence'
        ])
        ->add('patient', EntityType::class, [
    'class' => User::class,
    'choice_label' => 'firstname',
    'label' => 'Sélectionner le Patient',
    'query_builder' => function (UserRepository $repo) {
        return $repo->createQueryBuilder('u')
            ->where('u.roles LIKE :role')
            ->setParameter('role', '%ROLE_PATIENT%')
            ->orderBy('u.firstname', 'ASC');
    }
]);
}

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => OnlineVisit::class,
            'doctor' => null, // To be passed from controller
        ]);
    }
}
