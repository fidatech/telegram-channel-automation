<?php

namespace App\Enums;

/** How well-supported the core claim of a post is. */
enum EvidenceClass: string
{
    case EstablishedResearch = 'established_research';
    case MixedEvidence = 'mixed_evidence';
    case PopularConcept = 'popular_concept';
    case PracticalAdvice = 'practical_advice';
    case IllustrativeScenario = 'illustrative_scenario';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
