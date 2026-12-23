<?php

namespace App\Form;

use App\Entity\Server;
use App\Enum\Environment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ServerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Nom', 'help' => 'Celui que verront les personnes qui créent un projet.'])
            ->add('environment', EnumType::class, ['label' => 'Environnement', 'class' => Environment::class, 'choice_label' => static fn (Environment $e) => $e->label()])
            ->add('host', TextType::class, ['label' => 'Hôte'])
            ->add('sshPort', IntegerType::class, ['label' => 'Port SSH'])
            ->add('sshUser', TextType::class, ['label' => 'Compte SSH'])
            ->add('basePath', TextType::class, ['label' => 'Dossier des applications', 'help' => 'Chaque application y reçoit son propre sous-dossier.'])
            ->add('phpBinary', TextType::class, ['label' => 'Commande PHP', 'help' => 'Par exemple php ou /usr/bin/php8.3.'])
            ->add('webServer', ChoiceType::class, ['label' => 'Serveur web', 'choices' => ['Apache' => 'apache', 'Nginx' => 'nginx']])
            ->add('webUser', TextType::class, ['label' => 'Compte du serveur web', 'required' => false, 'help' => 'Vide si PHP tourne avec le compte SSH.']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Server::class]);
    }
}
