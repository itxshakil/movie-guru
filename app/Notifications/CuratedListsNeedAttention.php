<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner why curated lists are hidden after a lists:warm run, so a missing title or a pick that left its
 * platform can be swapped.
 */
final class CuratedListsNeedAttention extends Notification
{
    use Queueable;

    /**
     * @param list<string> $problems One line per problem, as lists:warm printed it.
     */
    public function __construct(public readonly array $problems) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = new MailMessage()
            ->subject('Curated lists need attention')
            ->line('The last lists:warm run left these problems. Hidden lists return 404 until they are fixed.');

        foreach ($this->problems as $problem) {
            $mail->line('- ' . $problem);
        }

        return $mail->line('Edit the list files in resources/lists, then run php artisan lists:warm --platforms.');
    }
}
