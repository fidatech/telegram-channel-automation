<?php

// Defaults for admin-editable settings (stored in system_settings; values saved there win).
return [
    'defaults' => [
        'operating_mode' => 'semi_automatic',          // manual | semi_automatic | fully_automatic
        'kill_switch' => false,                        // stops publishing and all paid AI requests
        'timezone' => 'Asia/Kabul',
        'canonical_target' => 10000,
        'posts_per_channel_daily' => 6,
        'publishing_horizon_days' => 30,
        'promote_approved' => true,                    // approved posts take the earliest upcoming slots from posts still waiting for review
        'schedule_unreviewed' => true,                 // fill the calendar with posts still waiting for review; only approved posts are ever published
        'image_horizon_days' => 7,
        'daily_image_time' => '03:00',
        'daily_image_count' => 6,
        'max_manual_image_batch' => 100,
        'shared_bilingual_images' => true,
        'default_aspect_ratio' => '1:1',
        'default_image_size' => '1080x1080',
        'automatic_paid_generation' => false,
        'automatic_image_generation' => false,         // daily run; turn on after adding a provider
        'default_image_provider_id' => null,           // null = the enabled provider with the lowest priority number
        'image_auto_approve' => false,
        'image_fallback_enabled' => true,
        'daily_image_max' => 42,                       // catch-up cap per daily run (7 days × 6 topics)
        'image_daily_budget' => null,                  // USD across all providers; null = no limit
        'image_monthly_budget' => null,
        'duplicate_threshold' => 0.75,                 // keyword Jaccard similarity that flags a near-duplicate topic
        'telegram_caption_limit' => 1024,
        'telegram_message_limit' => 4096,
        'min_minutes_between_posts' => 60,
        'publishing_paused' => false,                  // pause every channel (no posts go out; nothing is lost)
        'publish_grace_minutes' => 30,                 // a post more than this late (e.g. after downtime) is not sent; its topic returns to the library
        'admin_telegram_usernames' => ['mastaankhan'],
        'notification_email' => 'coderxboy@gmail.com',
    ],

    // Initial daily schedule, local time of each channel.
    'default_slots' => [
        ['08:00', 'Short psychology fact', ['short_fact', 'myth_fact', 'observation']],
        ['11:00', 'Human behaviour lesson', ['educational_lesson', 'observation_list', 'practical_lesson']],
        ['14:00', 'Educational explanation', ['explanation', 'research_summary', 'question_answer']],
        ['17:00', 'Illustrated psychology post', ['warning', 'self_protection', 'communication_technique']],
        ['20:00', 'Detailed psychological scenario', ['scenario', 'case_study', 'educational_story', 'hypothetical']],
        ['22:00', 'Poll, question or reflection', ['reflection', 'quiz', 'poll']],
    ],

    // cPanel: run a bounded queue worker from the scheduler every minute. VPS with Supervisor: set to false.
    'queue_worker_via_scheduler' => (bool) env('QUEUE_WORKER_VIA_SCHEDULER', true),

    // Where Claude's content batches live inside the repository.
    'content_library_path' => base_path('content-library'),
];
