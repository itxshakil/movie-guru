<div style="font-family: Arial, sans-serif; background: #f4f4f5; padding: 24px;">
    <div style="max-width: 720px; margin: 0 auto; background: #ffffff; border-radius: 8px; padding: 24px;">
        <h2 style="margin: 0 0 8px; font-size: 22px; color: #111827;">Slow queries on {{ $day }}</h2>
        <p style="margin: 0 0 24px; color: #374151;">
            {{ $different }} different {{ Str::plural('query', $different) }} took {{ $limit }} ms or longer. The slowest {{ $different === 1 ? 'is' : 'are' }} first.
        </p>

        @foreach ($queries as $query)
            <p style="margin: 0 0 8px; color: #111827;">
                <strong>{{ number_format($query->slowestMs / 1000, 2) }} seconds at worst</strong>, slow {{ $query->count }} {{ Str::plural('time', $query->count) }}
            </p>
            <pre style="margin: 0 0 24px; background: #1f2937; color: #e5e7eb; padding: 16px; border-radius: 6px; font-size: 13px; white-space: pre-wrap; word-break: break-word;">{{ $query->sql }}</pre>
        @endforeach

        @if ($hidden > 0)
            <p style="margin: 0; color: #374151;">{{ $hidden }} more in the slow-query log.</p>
        @endif
    </div>
</div>
