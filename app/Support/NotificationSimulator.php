<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationSimulator
{
    public static function isEnabled(): bool
    {
        return config('mail.default') === 'log';
    }

    public static function email(string $recipient, string $subject, string $body): bool
    {
        if (self::isEnabled()) {
            self::logEmail($recipient, $subject, $body);

            return true;
        }

        Mail::raw($body, static function ($message) use ($recipient, $subject): void {
            $message->to($recipient)->subject($subject);
        });

        return false;
    }

    public static function logEmail(string $recipient, string $subject, string $body): void
    {
        Log::channel('single')->info('LOCAL MAIL SIMULATION', [
            'to' => $recipient,
            'subject' => $subject,
            'body' => $body,
        ]);
    }

    public static function logOtp(string $purpose, string $recipient, string|int $code): bool
    {
        if (! self::isEnabled()) {
            return false;
        }

        Log::channel('single')->warning('LOCAL OTP SIMULATION', [
            'purpose' => $purpose,
            'recipient' => $recipient,
            'code' => (string) $code,
        ]);

        return true;
    }

    public static function logSms(string $recipient, string $body): bool
    {
        if (! self::isEnabled()) {
            return false;
        }

        Log::channel('single')->info('LOCAL SMS SIMULATION', [
            'to' => $recipient,
            'body' => $body,
        ]);

        return true;
    }
}
