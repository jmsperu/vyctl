<?php

namespace App\Services;

use App\Models\NotificationChannel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AlertNotifier
{
    public function send(NotificationChannel $channel, string $message, string $severity = 'warning'): bool
    {
        return match ($channel->type) {
            'slack' => $this->sendSlack($channel, $message, $severity),
            'email' => $this->sendEmail($channel, $message, $severity),
            'sms' => $this->sendGenericSms($channel, $message),
            'webhook' => $this->sendWebhook($channel, $message, $severity),
            'xcobean_sms' => $this->sendXcobeanSms($channel, $message),
            'twilio' => $this->sendTwilio($channel, $message),
            'telegram' => $this->sendTelegram($channel, $message, $severity),
            'teams' => $this->sendTeams($channel, $message, $severity),
            'discord' => $this->sendDiscord($channel, $message, $severity),
            'pagerduty' => $this->sendPagerDuty($channel, $message, $severity),
            'pushover' => $this->sendPushover($channel, $message, $severity),
            'ntfy' => $this->sendNtfy($channel, $message, $severity),
            'fcm' => $this->sendFcm($channel, $message, $severity),
            default => false,
        };
    }

    private function sendSlack(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $webhookUrl = $config['webhook_url'] ?? '';

            if (empty($webhookUrl)) {
                return false;
            }

            $color = match ($severity) {
                'critical' => '#dc3545',
                'warning' => '#ffc107',
                'info' => '#17a2b8',
                default => '#6c757d',
            };

            $response = Http::timeout(10)->post($webhookUrl, [
                'text' => $message,
                'attachments' => [
                    [
                        'color' => $color,
                        'text' => $message,
                        'fields' => [
                            [
                                'title' => 'Severity',
                                'value' => strtoupper($severity),
                                'short' => true,
                            ],
                        ],
                    ],
                ],
            ]);

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Slack send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendEmail(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $to = $config['to'] ?? '';

            if (empty($to)) {
                return false;
            }

            $transport = new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport(
                $config['smtp_host'] ?? 'localhost',
                (int) ($config['smtp_port'] ?? 587),
                ($config['smtp_encryption'] ?? 'tls') === 'tls',
            );

            if (!empty($config['smtp_user'])) {
                $transport->setUsername($config['smtp_user']);
                $transport->setPassword($config['smtp_pass'] ?? '');
            }

            $mailer = new \Symfony\Component\Mailer\Mailer($transport);

            $fromAddress = $config['from_address'] ?? 'alerts@vyos-ui.local';
            $fromName = $config['from_name'] ?? 'VyOS Alerts';

            $email = (new \Symfony\Component\Mime\Email())
                ->from(new \Symfony\Component\Mime\Address($fromAddress, $fromName))
                ->to($to)
                ->subject('[' . strtoupper($severity) . '] VyOS Alert')
                ->text($message)
                ->html('<h3 style="color: ' . match ($severity) {
                    'critical' => '#dc3545',
                    'warning' => '#ffc107',
                    default => '#17a2b8',
                } . '">[' . strtoupper($severity) . ']</h3><p>' . nl2br(e($message)) . '</p>');

            $mailer->send($email);

            return true;
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Email send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendGenericSms(NotificationChannel $channel, string $message): bool
    {
        try {
            $config = $channel->config;
            $apiUrl = $config['api_url'] ?? '';
            $method = strtoupper($config['api_method'] ?? 'POST');
            $headersRaw = $config['api_headers'] ?? '{}';
            $bodyTemplate = $config['api_body_template'] ?? '';
            $phoneNumbers = $config['phone_numbers'] ?? '';

            if (empty($apiUrl) || empty($phoneNumbers)) {
                return false;
            }

            $headers = is_array($headersRaw) ? $headersRaw : json_decode($headersRaw, true) ?: [];
            $phones = is_array($phoneNumbers) ? $phoneNumbers : array_map('trim', explode(',', $phoneNumbers));

            $allSuccess = true;

            foreach ($phones as $phone) {
                if (empty($phone)) {
                    continue;
                }

                $body = str_replace(
                    ['{message}', '{severity}', '{phone}'],
                    [$message, 'alert', $phone],
                    $bodyTemplate
                );

                $request = Http::timeout(10)->withHeaders($headers);

                if ($method === 'GET') {
                    $response = $request->get($apiUrl, json_decode($body, true) ?: []);
                } else {
                    $response = $request->withBody($body, 'application/json')->post($apiUrl);
                }

                if (!$response->successful()) {
                    $allSuccess = false;
                }
            }

            return $allSuccess;
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Generic SMS send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendWebhook(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $url = $config['url'] ?? '';
            $method = strtoupper($config['method'] ?? 'POST');
            $headersRaw = $config['headers'] ?? '{}';
            $bodyTemplate = $config['body_template'] ?? '';

            if (empty($url)) {
                return false;
            }

            $headers = is_array($headersRaw) ? $headersRaw : json_decode($headersRaw, true) ?: [];

            $body = str_replace(
                ['{message}', '{severity}', '{node}', '{metric}', '{value}'],
                [$message, $severity, '', '', ''],
                $bodyTemplate
            );

            $request = Http::timeout(10)->withHeaders($headers);

            if ($method === 'GET') {
                $response = $request->get($url, json_decode($body, true) ?: []);
            } else {
                $response = $request->withBody($body, 'application/json')->post($url);
            }

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Webhook send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendXcobeanSms(NotificationChannel $channel, string $message): bool
    {
        try {
            $config = $channel->config;
            $apiKey = $config['api_key'] ?? '';
            $senderId = $config['sender_id'] ?? '';
            $phoneNumbers = $config['phone_numbers'] ?? '';

            if (empty($apiKey) || empty($phoneNumbers)) {
                return false;
            }

            $phones = is_array($phoneNumbers) ? $phoneNumbers : array_map('trim', explode(',', $phoneNumbers));

            $allSuccess = true;

            foreach ($phones as $phone) {
                if (empty($phone)) {
                    continue;
                }

                $response = Http::timeout(10)->post('https://sms.xcobean.com/api/v1/send', [
                    'api_key' => $apiKey,
                    'sender_id' => $senderId,
                    'message' => $message,
                    'phone' => $phone,
                ]);

                if (!$response->successful()) {
                    $allSuccess = false;
                }
            }

            return $allSuccess;
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: XcoBean SMS send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendTwilio(NotificationChannel $channel, string $message): bool
    {
        try {
            $config = $channel->config;
            $accountSid = $config['account_sid'] ?? '';
            $authToken = $config['auth_token'] ?? '';
            $fromNumber = $config['from_number'] ?? '';
            $toNumbers = $config['to_numbers'] ?? '';

            if (empty($accountSid) || empty($authToken) || empty($fromNumber) || empty($toNumbers)) {
                return false;
            }

            $phones = is_array($toNumbers) ? $toNumbers : array_map('trim', explode(',', $toNumbers));

            $allSuccess = true;

            foreach ($phones as $phone) {
                if (empty($phone)) {
                    continue;
                }

                $response = Http::timeout(10)
                    ->asForm()
                    ->withBasicAuth($accountSid, $authToken)
                    ->post("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json", [
                        'From' => $fromNumber,
                        'To' => $phone,
                        'Body' => $message,
                    ]);

                if (!$response->successful()) {
                    $allSuccess = false;
                }
            }

            return $allSuccess;
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Twilio send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendTelegram(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $botToken = $config['bot_token'] ?? '';
            $chatId = $config['chat_id'] ?? '';

            if (empty($botToken) || empty($chatId)) {
                return false;
            }

            $emoji = match ($severity) {
                'critical' => '🔴',
                'warning' => '🟡',
                'info' => '🔵',
                default => '⚪',
            };

            $text = "{$emoji} *VyOS Alert [{$severity}]*\n\n{$message}";

            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'Markdown',
                'disable_web_page_preview' => true,
            ]);

            return $response->successful() && ($response->json('ok') === true);
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Telegram send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendTeams(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $webhookUrl = $config['teams_webhook_url'] ?? $config['webhook_url'] ?? '';

            if (empty($webhookUrl)) {
                return false;
            }

            $color = match ($severity) {
                'critical' => 'attention',
                'warning' => 'warning',
                'info' => 'accent',
                default => 'default',
            };

            // Adaptive Card format for Teams Workflows / Power Automate webhooks
            $payload = [
                'type' => 'message',
                'attachments' => [
                    [
                        'contentType' => 'application/vnd.microsoft.card.adaptive',
                        'content' => [
                            '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
                            'type' => 'AdaptiveCard',
                            'version' => '1.4',
                            'body' => [
                                [
                                    'type' => 'TextBlock',
                                    'text' => 'VyOS Alert [' . strtoupper($severity) . ']',
                                    'weight' => 'bolder',
                                    'size' => 'medium',
                                    'color' => $color,
                                ],
                                [
                                    'type' => 'TextBlock',
                                    'text' => $message,
                                    'wrap' => true,
                                ],
                            ],
                        ],
                    ],
                ],
            ];

            $response = Http::timeout(10)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($webhookUrl, $payload);

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Teams send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendDiscord(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $webhookUrl = $config['discord_webhook_url'] ?? $config['webhook_url'] ?? '';

            if (empty($webhookUrl)) {
                return false;
            }

            $color = match ($severity) {
                'critical' => 0xDC3545,
                'warning' => 0xFFC107,
                'info' => 0x17A2B8,
                default => 0x6C757D,
            };

            $response = Http::timeout(10)->post($webhookUrl, [
                'embeds' => [
                    [
                        'title' => 'VyOS Alert [' . strtoupper($severity) . ']',
                        'description' => $message,
                        'color' => $color,
                        'timestamp' => now()->toIso8601String(),
                        'footer' => ['text' => 'VyOS UI Alerting'],
                    ],
                ],
            ]);

            return $response->status() === 204 || $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Discord send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendPagerDuty(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $routingKey = $config['routing_key'] ?? '';

            if (empty($routingKey)) {
                return false;
            }

            $pdSeverity = match ($severity) {
                'critical' => 'critical',
                'warning' => 'warning',
                'info' => 'info',
                default => 'warning',
            };

            $response = Http::timeout(10)->post('https://events.pagerduty.com/v2/enqueue', [
                'routing_key' => $routingKey,
                'event_action' => 'trigger',
                'payload' => [
                    'summary' => $message,
                    'severity' => $pdSeverity,
                    'source' => 'vyos-ui',
                    'component' => $config['pd_component'] ?? $config['component'] ?? 'network',
                    'group' => $config['pd_group'] ?? $config['group'] ?? 'vyos',
                    'timestamp' => now()->toIso8601String(),
                ],
                'dedup_key' => $config['dedup_key'] ?? null,
            ]);

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: PagerDuty send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendPushover(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $appToken = $config['app_token'] ?? '';
            $userKey = $config['user_key'] ?? '';

            if (empty($appToken) || empty($userKey)) {
                return false;
            }

            $priority = match ($severity) {
                'critical' => 2,   // requires acknowledgement
                'warning' => 1,    // high priority
                'info' => 0,       // normal
                default => 0,
            };

            $payload = [
                'token' => $appToken,
                'user' => $userKey,
                'message' => $message,
                'title' => 'VyOS Alert [' . strtoupper($severity) . ']',
                'priority' => $priority,
                'sound' => $config['pushover_sound'] ?? $config['sound'] ?? ($severity === 'critical' ? 'siren' : 'pushover'),
            ];

            // Priority 2 (emergency) requires retry and expire params
            if ($priority === 2) {
                $payload['retry'] = 60;
                $payload['expire'] = 600;
            }

            $device = $config['pushover_device'] ?? $config['device'] ?? '';
            if (!empty($device)) {
                $payload['device'] = $device;
            }

            $response = Http::timeout(10)->asForm()->post('https://api.pushover.net/1/messages.json', $payload);

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Pushover send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendNtfy(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $serverUrl = rtrim($config['ntfy_server_url'] ?? $config['server_url'] ?? 'https://ntfy.sh', '/');
            $topic = $config['ntfy_topic'] ?? $config['topic'] ?? '';

            if (empty($topic)) {
                return false;
            }

            $priority = match ($severity) {
                'critical' => '5',
                'warning' => '4',
                'info' => '3',
                default => '3',
            };

            $tags = match ($severity) {
                'critical' => 'rotating_light,skull',
                'warning' => 'warning',
                'info' => 'information_source',
                default => 'bell',
            };

            $headers = [
                'Title' => 'VyOS Alert [' . strtoupper($severity) . ']',
                'Priority' => $priority,
                'Tags' => $tags,
            ];

            $token = $config['ntfy_token'] ?? $config['token'] ?? '';
            if (!empty($token)) {
                $headers['Authorization'] = 'Bearer ' . $token;
            }

            $clickUrl = $config['ntfy_click_url'] ?? $config['click_url'] ?? '';
            if (!empty($clickUrl)) {
                $headers['Click'] = $clickUrl;
            }

            $response = Http::timeout(10)
                ->withHeaders($headers)
                ->withBody($message, 'text/plain')
                ->post("{$serverUrl}/{$topic}");

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: Ntfy send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private function sendFcm(NotificationChannel $channel, string $message, string $severity): bool
    {
        try {
            $config = $channel->config;
            $serverKey = $config['fcm_server_key'] ?? $config['server_key'] ?? '';
            $fcmTokens = $config['fcm_device_tokens'] ?? $config['device_tokens'] ?? '';

            if (empty($serverKey) || empty($fcmTokens)) {
                return false;
            }

            $tokens = is_array($fcmTokens) ? $fcmTokens : array_filter(array_map('trim', explode("\n", $fcmTokens)));

            if (empty($tokens)) {
                return false;
            }

            $priority = match ($severity) {
                'critical' => 'high',
                default => 'normal',
            };

            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'key=' . $serverKey,
                    'Content-Type' => 'application/json',
                ])
                ->post('https://fcm.googleapis.com/fcm/send', [
                    'registration_ids' => array_values($tokens),
                    'priority' => $priority,
                    'notification' => [
                        'title' => 'VyOS Alert [' . strtoupper($severity) . ']',
                        'body' => $message,
                        'sound' => $severity === 'critical' ? 'alarm' : 'default',
                        'click_action' => 'OPEN_ALERTS',
                    ],
                    'data' => [
                        'severity' => $severity,
                        'message' => $message,
                        'timestamp' => now()->toIso8601String(),
                        'type' => 'alert',
                    ],
                ]);

            return $response->successful();
        } catch (\Exception $e) {
            Log::warning('AlertNotifier: FCM send failed', ['error' => $e->getMessage()]);
            return false;
        }
    }
}
