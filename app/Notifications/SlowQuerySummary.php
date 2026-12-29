<?php

declare(strict_types=1);

namespace App\Notifications;

use App\DTOs\SlowQuery;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One email a day with the queries that were slow the day before.
 */
final class SlowQuerySummary extends Notification
{
    use Queueable;

    private const int MOST_SHOWN = 10;

    /**
     * @param non-empty-list<SlowQuery> $queries Slowest first.
     */
    public function __construct(
        public readonly string $day,
        public readonly array $queries,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return new MailMessage()
            ->subject(sprintf('Slow queries on %s: %d', $this->day, array_sum(array_column($this->queries, 'count'))))
            ->view('emails.slow-query-summary', [
                'day' => $this->day,
                'limit' => config()->integer('database.slow_query_ms'),
                'different' => count($this->queries),
                'queries' => array_slice($this->queries, 0, self::MOST_SHOWN),
                'hidden' => max(0, count($this->queries) - self::MOST_SHOWN),
            ]);
    }
}
