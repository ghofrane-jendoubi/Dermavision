<?php
// src/Form/EducationalContentType.php
namespace App\Form;

use App\Entity\EducationalContent;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EducationalContentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('title', TextType::class)
            ->add('description', TextType::class, ['required' => false])
            ->add('type', ChoiceType::class, [
                'choices' => [
                    'Document' => 'document',
                    'Vidéo' => 'video',
                    'YouTube' => 'youtube',
                ],
            ])
            ->add('path', TextType::class, [
                'label' => 'URL YouTube ou nom de fichier',
                'required' => false,
            ])
            ->add('file', FileType::class, [
                'label' => 'Fichier à uploader',
                'mapped' => false,
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => EducationalContent::class,
        ]);
    }
}
