<?php

namespace App\Form;

use App\Entity\DepartmentBundle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DepartmentBundleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $code = ['class' => 'code', 'rows' => 7, 'spellcheck' => 'false'];
        $builder
            ->add('name', TextType::class, ['label' => 'Nom affiché'])
            ->add('description', TextareaType::class, ['label' => 'À quoi il sert', 'required' => false, 'attr' => ['rows' => 2]])
            ->add('package', TextType::class, ['label' => 'Paquet Composer', 'attr' => ['placeholder' => 'organisation/mon-bundle']])
            ->add('constraint', TextType::class, ['label' => 'Version', 'help' => 'Contrainte Composer : ^2.0, dev-main, *'])
            ->add('repositoryType', ChoiceType::class, ['label' => 'Provenance', 'required' => false, 'placeholder' => 'Packagist', 'choices' => ['Dépôt Git' => 'vcs', 'Registre Composer (GitLab, Satis)' => 'composer']])
            ->add('repositoryUrl', TextType::class, ['label' => 'Adresse du dépôt ou du registre', 'required' => false, 'help' => 'Vide pour un paquet disponible sur Packagist.'])
            ->add('bundleClass', TextType::class, ['label' => 'Classe du bundle', 'required' => false, 'help' => 'Ajoutée à config/bundles.php si Symfony Flex ne le fait pas.', 'attr' => ['class' => 'code', 'placeholder' => 'Organisation\\MonBundle\\OrganisationMonBundle']])
            ->add('configYaml', TextareaType::class, ['label' => 'Configuration', 'required' => false, 'help' => 'Contenu du fichier placé dans config/packages/.', 'attr' => $code])
            ->add('routesYaml', TextareaType::class, ['label' => 'Routes', 'required' => false, 'help' => 'Contenu du fichier placé dans config/routes/.', 'attr' => ['rows' => 4] + $code])
            ->add('envVars', TextareaType::class, ['label' => 'Variables d\'environnement', 'required' => false, 'help' => 'Une ligne CLE=valeur par variable. Ces valeurs sont commitées : aucun secret ici.', 'attr' => ['rows' => 4] + $code])
            ->add('enabled', CheckboxType::class, ['label' => 'Proposé à la création d\'un projet', 'required' => false])
            ->add('selectedByDefault', CheckboxType::class, ['label' => 'Coché d\'avance dans les nouveaux projets', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DepartmentBundle::class]);
    }
}
