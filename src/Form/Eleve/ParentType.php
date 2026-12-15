<?php

namespace App\Form\Eleve;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;

class ParentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('nouveauxParents', CollectionType::class, [
            'entry_type' => ParentNouveauType::class,
            'entry_options' => ['label' => false],
            'label' => 'Ajouter un parent',
            'allow_add' => true,
            'allow_delete' => true,
            'mapped' => false,
            'required' => false,
            'attr' => ['class' => 'js-nouveaux-parents'],
        ]);
    }
}