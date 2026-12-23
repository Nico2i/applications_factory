<?php

namespace App\Generator\Step;

use App\Entity\Project;
use App\Generator\Context;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.generation_step')]
interface StepInterface
{
    /**
     * Occurrences de l'étape pour ce projet : clé => libellé. Tableau vide si elle ne s'applique pas.
     *
     * @return array<string, string>
     */
    public function plan(Project $project): array;

    /** Doit pouvoir être rejouée : une génération en échec reprend à l'étape interrompue. */
    public function run(Context $context, string $key): void;
}
