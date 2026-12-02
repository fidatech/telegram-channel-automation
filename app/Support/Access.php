<?php

namespace App\Support;

/** Roles and permissions. Super administrators pass every check (see AppServiceProvider). */
class Access
{
    public const PERMISSIONS = [
        'content.view' => 'View the content library',
        'content.edit' => 'Edit content',
        'content.approve' => 'Approve or reject content',
        'content.import' => 'Import and export content',
        'review.pashto' => 'Review Pashto posts',
        'review.dari' => 'Review Dari posts',
        'media.manage' => 'Manage images and media',
        'publishing.manage' => 'Schedule and publish',
        'channels.manage' => 'Manage channels and bots',
        'providers.manage' => 'Manage AI providers and API keys',
        'budgets.manage' => 'Change budgets and paid providers',
        'settings.manage' => 'Change system settings',
        'users.manage' => 'Manage users and roles',
        'analytics.view' => 'View analytics',
        'system.backup' => 'Back up and restore',
    ];

    public const ROLES = [
        'super_admin' => ['Super administrator', ['*']],
        'administrator' => ['Administrator', ['content.view', 'content.edit', 'content.approve', 'content.import', 'review.pashto', 'review.dari', 'media.manage', 'publishing.manage', 'channels.manage', 'providers.manage', 'settings.manage', 'analytics.view']],
        'content_manager' => ['Content manager', ['content.view', 'content.edit', 'content.approve', 'content.import', 'review.pashto', 'review.dari', 'publishing.manage', 'analytics.view']],
        'pashto_editor' => ['Pashto editor', ['content.view', 'content.edit', 'review.pashto']],
        'dari_editor' => ['Dari editor', ['content.view', 'content.edit', 'review.dari']],
        'research_reviewer' => ['Research reviewer', ['content.view', 'content.approve']],
        'media_designer' => ['Media designer', ['content.view', 'media.manage']],
        'social_media_manager' => ['Social media manager', ['content.view', 'publishing.manage', 'channels.manage', 'analytics.view']],
        'analytics_viewer' => ['Analytics viewer', ['analytics.view']],
    ];
}
