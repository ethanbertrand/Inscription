<?php

namespace App\Form\Eleve;

use App\Entity\Statut;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

class ParentNouveauType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Nom', TextType::class, ['required' => false])
            ->add('Prenom', TextType::class, ['label' => 'Prénom', 'required' => false])
            ->add('Adresse', TextType::class, ['required' => false])
            ->add('Tel_portable', TextType::class, ['label' => 'Téléphone portable', 'required' => false])
            ->add('Tel_fixe', TextType::class, ['label' => 'Téléphone fixe', 'required' => false])
            ->add('Tel_entreprise', TextType::class, ['label' => 'Téléphone entreprise', 'required' => false])
            ->add('Poste', TextType::class, ['required' => false])
            ->add('Statut_parent', EntityType::class, [
                'class' => Statut::class,
                'choice_label' => 'Libelle',   // à adapter à la propriété lisible de Statut
                'label' => 'Statut',
                'placeholder' => 'Sélectionnez un statut',
                'required' => false,
            ]);
    }
}