<?php

namespace App\Form;

use App\Entity\DatabaseConnection;
use App\Entity\DepartmentBundle;
use App\Entity\Project;
use App\Enum\Frontend;
use App\Enum\ProjectOption;
use App\Enum\SsoMode;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Project $project */
        $project = $builder->getData();
        $chosenBundles = $project->bundles->map(static fn (DepartmentBundle $b) => $b->getId())->toArray();
        $collection = ['allow_add' => true, 'allow_delete' => true, 'by_reference' => false, 'label' => false, 'error_bubbling' => false];
        // Une fois le dépôt créé, son emplacement ne peut plus changer.
        $repositoryExists = null !== $project->gitlabProjectId;

        $builder
            ->add('name', TextType::class, ['label' => 'Nom du projet'])
            ->add('slug', TextType::class, ['label' => 'Identifiant technique', 'disabled' => $repositoryExists, 'help' => 'Chemin GitLab et nom du dossier sur les serveurs.'])
            ->add('description', TextareaType::class, ['label' => 'Description', 'required' => false, 'attr' => ['rows' => 2]])
            ->add('symfonyVersion', ChoiceType::class, ['label' => 'Version de Symfony', 'choices' => ['7.4 (support long, conseillée)' => '7.4', '8.2 (dernière version stable)' => '8.2', '6.4 (correctifs de sécurité seulement)' => '6.4']])
            ->add('phpVersion', ChoiceType::class, ['label' => 'PHP des serveurs', 'choices' => array_combine(Project::PHP_VERSIONS, Project::PHP_VERSIONS)])
            ->add('locale', ChoiceType::class, ['label' => 'Langue par défaut', 'choices' => ['Français' => 'fr', 'Anglais' => 'en', 'Breton' => 'br']])

            ->add('gitlabEnabled', CheckboxType::class, ['label' => 'Créer un dépôt GitLab', 'required' => false, 'disabled' => $repositoryExists])
            ->add('gitlabGroup', TextType::class, ['label' => 'Groupe GitLab', 'required' => false, 'disabled' => $repositoryExists, 'help' => 'Chemin complet du groupe.', 'attr' => ['list' => 'gitlab-groups', 'autocomplete' => 'off']])
            ->add('gitlabVisibility', ChoiceType::class, ['label' => 'Visibilité', 'disabled' => $repositoryExists, 'choices' => ['Privé' => 'private', 'Interne' => 'internal']])
            ->add('defaultBranch', TextType::class, ['label' => 'Branche principale'])

            ->add('targets', CollectionType::class, ['entry_type' => DeploymentTargetType::class, 'entry_options' => ['label' => false]] + $collection)
            ->add('connections', CollectionType::class, ['entry_type' => DatabaseConnectionType::class, 'prototype_data' => new DatabaseConnection(), 'entry_options' => ['label' => false]] + $collection)

            ->add('frontend', EnumType::class, ['label' => false, 'class' => Frontend::class, 'expanded' => true, 'choice_label' => static fn (Frontend $f) => $f->label(), 'choice_attr' => static fn (Frontend $f) => ['data-help' => $f->help(), 'data-icon' => $f->icon()]])

            ->add('bundles', EntityType::class, [
                'label' => false,
                'class' => DepartmentBundle::class,
                'multiple' => true,
                'expanded' => true,
                'choice_attr' => static fn (DepartmentBundle $b) => ['data-help' => trim($b->description.' ('.$b->package.')'), 'data-icon' => 'package'],
                'query_builder' => static function (EntityRepository $r) use ($chosenBundles) {
                    $qb = $r->createQueryBuilder('b')->where('b.enabled = true')->orderBy('b.name');

                    // Un bundle retiré du catalogue reste visible dans les projets qui l'avaient choisi.
                    return $chosenBundles ? $qb->orWhere('b.id IN (:chosen)')->setParameter('chosen', $chosenBundles) : $qb;
                },
            ])

            ->add('sso', EnumType::class, ['label' => false, 'class' => SsoMode::class, 'expanded' => true, 'choice_label' => static fn (SsoMode $s) => $s->label(), 'choice_attr' => static fn (SsoMode $s) => ['data-help' => $s->help(), 'data-icon' => $s->icon()]])
            ->add('ssoHeader', TextType::class, ['label' => 'En-tête qui porte l\'identifiant', 'empty_data' => 'Auth-User'])
            ->add('oidcPortalUrl', UrlType::class, ['label' => 'Adresse du portail LemonLDAP', 'required' => false, 'default_protocol' => 'https', 'attr' => ['placeholder' => 'https://']])
            ->add('oidcClientId', TextType::class, ['label' => 'Identifiant du client', 'required' => false])
            ->add('oidcClientSecret', PasswordType::class, [
                'label' => 'Secret du client',
                'required' => false,
                'help' => 'Peut aussi se définir serveur par serveur avec OIDC_CLIENT_SECRET.',
                'attr' => ['autocomplete' => 'new-password'] + (null !== $project->oidcClientSecret ? ['placeholder' => 'enregistré, inchangé'] : []),
                'setter' => static function (Project $project, ?string $value): void {
                    if (null !== $value) {
                        $project->oidcClientSecret = $value;
                    }
                },
            ])

            ->add('options', ChoiceType::class, [
                'label' => false,
                'multiple' => true,
                'expanded' => true,
                'choices' => Project::optionValues(),
                'choice_label' => static fn (string $o) => ProjectOption::from($o)->label(),
                'choice_attr' => static fn (string $o) => ['data-help' => ProjectOption::from($o)->help(), 'data-icon' => ProjectOption::from($o)->icon()],
            ])
            ->add('extraPackages', TextareaType::class, ['label' => 'Autres paquets Composer', 'required' => false, 'help' => 'Un par ligne, avec sa version si besoin : organisation/paquet:^1.0.', 'attr' => ['rows' => 3, 'class' => 'code', 'spellcheck' => 'false']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Project::class]);
    }
}
