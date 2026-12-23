<?php

namespace App\Form;

use App\Entity\DeploymentTarget;
use App\Entity\Server;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DeploymentTargetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('server', EntityType::class, [
                'label' => 'Serveur',
                'class' => Server::class,
                'placeholder' => 'Choisir un serveur',
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('s')->orderBy('s.name'),
            ])
            ->add('url', UrlType::class, ['label' => 'Adresse de l\'application', 'required' => false, 'default_protocol' => 'https', 'attr' => ['placeholder' => 'https://']])
            ->add('extraEnv', TextareaType::class, [
                'label' => 'Variables propres à ce serveur',
                'required' => false,
                'help' => 'Une ligne CLE=valeur par variable, écrite dans .env.local. Elles l\'emportent sur les réglages ci-dessus.',
                'attr' => ['rows' => 2, 'class' => 'code', 'spellcheck' => 'false', 'placeholder' => 'MAILER_DSN=smtp://…'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DeploymentTarget::class]);
    }
}
