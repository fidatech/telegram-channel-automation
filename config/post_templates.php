<?php

// Telegram text layouts. The renderer rotates them by format and content id so the channels
// don't look machine-made. Every template only uses Telegram-safe HTML produced by the renderer.
// title: bold|bold_italic   takeaway: quote|italic|pin|plain   divider: line shown between body and takeaway
return [
    'classic'      => ['emoji' => '🧠', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => ''],
    'insight'      => ['emoji' => '💡', 'title' => 'bold', 'takeaway' => 'italic', 'divider' => ''],
    'warning'      => ['emoji' => '⚠️', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => ''],
    'shield'       => ['emoji' => '🛡', 'title' => 'bold', 'takeaway' => 'pin', 'divider' => ''],
    'eye'          => ['emoji' => '👁', 'title' => 'bold_italic', 'takeaway' => 'quote', 'divider' => ''],
    'key'          => ['emoji' => '🗝', 'title' => 'bold', 'takeaway' => 'italic', 'divider' => '┄┄┄┄┄┄┄┄'],
    'mirror'       => ['emoji' => '🪞', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => ''],
    'scale'        => ['emoji' => '⚖️', 'title' => 'bold', 'takeaway' => 'pin', 'divider' => ''],
    'myth'         => ['emoji' => '❌', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => ''],
    'question'     => ['emoji' => '❓', 'title' => 'bold', 'takeaway' => 'italic', 'divider' => ''],
    'story'        => ['emoji' => '📖', 'title' => 'bold_italic', 'takeaway' => 'quote', 'divider' => '• • •'],
    'case'         => ['emoji' => '🔍', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => ''],
    'list'         => ['emoji' => '📋', 'title' => 'bold', 'takeaway' => 'pin', 'divider' => ''],
    'research'     => ['emoji' => '🔬', 'title' => 'bold', 'takeaway' => 'italic', 'divider' => ''],
    'talk'         => ['emoji' => '🗣', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => ''],
    'reflection'   => ['emoji' => '🌙', 'title' => 'bold_italic', 'takeaway' => 'italic', 'divider' => ''],
    'strength'     => ['emoji' => '🧭', 'title' => 'bold', 'takeaway' => 'pin', 'divider' => ''],
    'heart'        => ['emoji' => '🤍', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => ''],
    'chess'        => ['emoji' => '♟', 'title' => 'bold', 'takeaway' => 'quote', 'divider' => '┄┄┄┄┄┄┄┄'],
    'quiz'         => ['emoji' => '🎯', 'title' => 'bold', 'takeaway' => 'plain', 'divider' => ''],
];
