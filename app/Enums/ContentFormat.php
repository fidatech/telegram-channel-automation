<?php

namespace App\Enums;

enum ContentFormat: string
{
    case ShortFact = 'short_fact';
    case Explanation = 'explanation';
    case Scenario = 'scenario';
    case Observation = 'observation';
    case Warning = 'warning';
    case MythFact = 'myth_fact';
    case QuestionAnswer = 'question_answer';
    case ObservationList = 'observation_list';
    case CaseStudy = 'case_study';
    case EducationalStory = 'educational_story';
    case Hypothetical = 'hypothetical';
    case PracticalLesson = 'practical_lesson';
    case ResearchSummary = 'research_summary';
    case SelfProtection = 'self_protection';
    case CommunicationTechnique = 'communication_technique';
    case Quiz = 'quiz';
    case Poll = 'poll';
    case Reflection = 'reflection';
    case EducationalLesson = 'educational_lesson';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
