<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>{{ $data->type === 'weekly' ? 'Weekly' : 'Monthly' }} Admin Digest</title>
    @include('emails.newsletter.partials.styles')
</head>
<body
    style="margin:0;padding:0;background:#f5f5f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="mg-outer"
       style="background:#f5f5f7;padding:40px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">

                <!-- Logo -->
                <tr>
                    <td align="center" style="padding-bottom:32px;">
                        <img src="{{ config('app.url') }}/icons/ios/64.png" alt="Movie Guru" width="48" height="48"
                             style="border-radius:12px;display:block;margin:0 auto 12px;"/>
                        <span
                            style="font-size:17px;font-weight:700;color:#1d1d1f;letter-spacing:-0.3px;">Movie Guru</span>
                    </td>
                </tr>

                <!-- Hero card -->
                <tr>
                    <td class="mg-card"
                        style="background:#ffffff;border-radius:20px;padding:40px 40px 16px;box-shadow:0 2px 20px rgba(0,0,0,0.06);">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            <tr>
                                <td style="padding:0 0 32px;">
                        <p style="margin:0 0 8px;font-size:13px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#86868b;">
                            {{ $data->type === 'weekly' ? 'Weekly Digest' : 'Monthly Digest' }}</p>
                        <h1 style="margin:0 0 12px;font-size:26px;font-weight:700;color:#1d1d1f;letter-spacing:-0.5px;line-height:1.2;">
                            Admin Activity Summary
                        </h1>
                        <p style="margin:0;font-size:15px;color:#515154;line-height:1.6;">
                            {{ $data->periodStart->toFormattedDateString() }} - {{ $data->periodEnd->toFormattedDateString() }}
                        </p>
                                </td>
                            </tr>

                            <!-- Counts -->
                            <tr>
                                <td style="padding:0 0 8px;">
                                    <p style="margin:0 0 16px;font-size:13px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#86868b;">
                                        Activity</p>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:0 0 24px;">
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                           style="border:1px solid #e8e8ed;border-radius:16px;overflow:hidden;">
                                        @php
                                            $rows = [
                                                'New Signups' => $data->newSignupsCount,
                                                'Newsletter Subscribes' => $data->newsletterSubscribesCount,
                                                'Newsletter Unsubscribes' => $data->newsletterUnsubscribesCount,
                                                'Contact Submissions' => $data->contactSubmissionsCount,
                                                'Watchlist Adds' => $data->watchlistAddsCount,
                                                'New Movies Added' => $data->newMoviesCount,
                                                'Error Log Lines' => $data->errorLogCount,
                                            ];
                                        @endphp
                                        @foreach($rows as $label => $value)
                                            <tr>
                                                <td style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;color:#515154;">{{ $label }}</td>
                                                <td align="right" style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;font-weight:700;color:#1d1d1f;">{{ $value }}</td>
                                            </tr>
                                        @endforeach
                                    </table>
                                </td>
                            </tr>

                            @if(count($data->newSignups) > 0)
                                <!-- New signups list -->
                                <tr>
                                    <td style="padding:0 0 8px;">
                                        <p style="margin:0 0 16px;font-size:13px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#86868b;">
                                            New Signups</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:0 0 24px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                               style="border:1px solid #e8e8ed;border-radius:16px;overflow:hidden;">
                                            @foreach($data->newSignups as $signup)
                                                <tr>
                                                    <td style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;color:#1d1d1f;">{{ $signup['name'] }}</td>
                                                    <td align="right" style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;color:#86868b;word-break:break-all;">{{ $signup['email'] }}</td>
                                                </tr>
                                            @endforeach
                                        </table>
                                    </td>
                                </tr>
                            @endif

                            @if($data->type === 'monthly' && count($data->topSearches) > 0)
                                <!-- Top searches -->
                                <tr>
                                    <td style="padding:0 0 8px;">
                                        <p style="margin:0 0 16px;font-size:13px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#86868b;">
                                            Top Searches</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:0 0 24px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                               style="border:1px solid #e8e8ed;border-radius:16px;overflow:hidden;">
                                            @foreach($data->topSearches as $search)
                                                <tr>
                                                    <td style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;color:#1d1d1f;">{{ $search['query'] }}</td>
                                                    <td align="right" style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;color:#86868b;">{{ $search['count'] }}</td>
                                                </tr>
                                            @endforeach
                                        </table>
                                    </td>
                                </tr>
                            @endif

                            @if(count($data->listSuggestions) > 0)
                                <!-- New picks for curated lists -->
                                <tr>
                                    <td style="padding:0 0 8px;">
                                        <p style="margin:0 0 16px;font-size:13px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#86868b;">
                                            New picks for your lists</p>
                                    </td>
                                </tr>
                                @foreach($data->listSuggestions as $suggestions)
                                    <tr>
                                        <td style="padding:0 0 24px;">
                                            <p style="margin:0 0 8px;font-size:15px;font-weight:600;color:#1d1d1f;">
                                                <a href="{{ route('lists.show', $suggestions->slug) }}" style="color:#1d1d1f;text-decoration:none;">{{ $suggestions->title }}</a>
                                            </p>
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                                                   style="border:1px solid #e8e8ed;border-radius:16px;overflow:hidden;">
                                                @foreach($suggestions->titles as $title)
                                                    <tr>
                                                        <td style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;">
                                                            <a href="{{ route('movie.detail.full', $title['imdb_id']) }}" style="color:#0071e3;text-decoration:none;">{{ $title['title'] }}</a>
                                                            <span style="color:#86868b;">{{ $title['year'] }} · {{ $title['imdb_id'] }}</span>
                                                        </td>
                                                        <td align="right" style="padding:14px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid #e8e8ed;' }}font-size:14px;color:#86868b;">IMDb {{ $title['imdb_rating'] }}</td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                        </table>
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td align="center" style="padding:28px 0 0;">
                        <p style="margin:0;font-size:12px;color:#86868b;line-height:1.6;">
                            Automated admin digest from Movie Guru.
                        </p>
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>
</body>
</html>
