<?php

namespace App\Form;

use App\Entity\DatabaseConnection;
use App\Enum\DatabaseDriver;
use App\Enum\Environment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DatabaseConnectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Connexion'])
            ->add('environment', EnumType::class, ['label' => 'Environnement', 'class' => Environment::class, 'choice_label' => static fn (Environment $e) => $e->label()])
            ->add('driver', EnumType::class, ['label' => 'Type', 'class' => DatabaseDriver::class, 'choice_label' => static fn (DatabaseDriver $d) => $d->label()])
            ->add('host', TextType::class, ['label' => 'Hôte', 'required' => false])
            ->add('port', IntegerType::class, ['label' => 'Port', 'required' => false, 'attr' => ['placeholder' => 'par défaut']])
            ->add('databaseName', TextType::class, ['label' => 'Base'])
            ->add('username', TextType::class, ['label' => 'Compte', 'required' => false])
            ->add('password', PasswordType::class, [
                'label' => 'Mot de passe',
                'required' => false,
                'attr' => ['autocomplete' => 'new-password'],
                // Le mot de passe enregistré n'est jamais renvoyé au navigateur ; un champ vide le conserve.
                'setter' => static function (DatabaseConnection $connection, ?string $value): void {
                    if (null !== $value) {
                        $connection->password = $value;
                    }
                },
            ])
            ->add('serverVersion', TextType::class, ['label' => 'Version', 'required' => false, 'attr' => ['placeholder' => 'ex. 16']])
            ->add('createIfMissing', CheckboxType::class, ['label' => 'Créer la base si elle n\'existe pas', 'required' => false]);
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        if (null !== $form->getData()?->password) {
            $view['password']->vars['attr']['placeholder'] = 'enregistré, inchangé';
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DatabaseConnection::class]);
    }
}
