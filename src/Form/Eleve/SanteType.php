<?php

namespace App\Form\Eleve;

use App\Entity\ATransport;
use App\Entity\AssuranceScolaire;
use App\Entity\CentreSecuriteSocial;
use App\Entity\Classe;
use App\Entity\Commune;
use App\Entity\Eleve;
use App\Entity\Etablissement;
use App\Entity\LangueEleve;
use App\Entity\MDL;
use App\Entity\Medecin;
use App\Entity\Nationalite;
use App\Entity\NationaliteEleve;
use App\Entity\ParentsEleve;
use App\Entity\Regime;
use App\Entity\SecuriteSocial;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Event\PostSetDataEvent;
use Symfony\Component\Form\FormEvents;
class SanteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('medecin_eleve', EntityType::class, [
    'class' => Medecin::class,
    'choice_label' => fn (Medecin $m) => $m->getNom().' '.$m->getPrenom(),
    'placeholder' => 'Sélectionnez un médecin',
    'required' => false,
    'mapped' => false,
    'row_attr' => ['class' => 'js-row-medecin-select'],
            ])
            ->add('ajouterMedecin', CheckboxType::class, [
                'label' => "Mon médecin n'est pas dans la liste",
                'mapped' => false,
                'required' => false,
            ])
            ->add('nouveauMedecinNom', TextType::class, [
                'label' => 'Nom du médecin',
                'mapped' => false,
                'required' => false,
                'row_attr' => ['class' => 'js-row-medecin-new'],
            ])
            ->add('nouveauMedecinPrenom', TextType::class, [
                'label' => 'Prénom du médecin',
                'mapped' => false,
                'required' => false,
                'row_attr' => ['class' => 'js-row-medecin-new'],
            ])
            ->add('nouveauMedecinAdresse', TextType::class, [
                'label' => 'Adresse du médecin',
                'mapped' => false,
                'required' => false,
                'row_attr' => ['class' => 'js-row-medecin-new'],
            ])
            ->add('nouveauMedecinTel', TextType::class, [
                'label' => 'Téléphone du médecin',
                'mapped' => false,
                'required' => false,
                'row_attr' => ['class' => 'js-row-medecin-new'],
            ])
            ->add('secu_eleve', EntityType::class, [
                'class' => SecuriteSocial::class,
                'choice_label' => 'Nom',
                'placeholder' => 'Sélectionnez un centre de sécurité sociale',
                'required' => false,
                'mapped' => false,
                'row_attr' => ['class' => 'js-row-secu-select'],
            ])
            ->add('ajouterSecu', CheckboxType::class, [
                'label' => "Mon centre n'est pas dans la liste",
                'mapped' => false,
                'required' => false,
            ])
            ->add('nouvelleSecuNom', TextType::class, [
                'label' => 'Nom du centre',
                'mapped' => false,
                'required' => false,
                'row_attr' => ['class' => 'js-row-secu-new'],
            ])
            ->add('nouvelleSecuAdresse', TextType::class, [
                'label' => 'Adresse du centre',
                'mapped' => false,
                'required' => false,
                'row_attr' => ['class' => 'js-row-secu-new'],
            ])
            ->add('date_vaccin', DateType::class, ['widget' => 'single_text'])
            ->add('Remarque_sante');
            $builder->addEventListener(FormEvents::POST_SET_DATA, function (PostSetDataEvent $event) {
                $eleve = $event->getForm()->getData();
                if ($eleve instanceof Eleve) {
                    $event->getForm()->get('medecin_eleve')->setData($eleve->getMedecinEleve());
                }
            });
    
            $builder->addEventListener(FormEvents::POST_SET_DATA, function (PostSetDataEvent $event) {
                $eleve = $event->getForm()->getData();
                if ($eleve instanceof Eleve) {
                    $event->getForm()->get('medecin_eleve')->setData($eleve->getMedecinEleve());
                    $event->getForm()->get('secu_eleve')->setData($eleve->getSecuEleve());
                }
            });
            }  
}
