<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * One in-app notification type for the whole placement flow.
 * Includes drive, stage, interview, offer and placement updates.
 */
class PlacementNotice extends Notification
{
    public function __construct(
        private string $kind,
        private string $title,
        private ?string $body = null,
        private array $data = [],
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body] + $this->data;
    }
}
