<?php

namespace App\Services;

use App\Jobs\SendMailJob;
use App\Mail\SmtpTestMail;
use App\Models\CustomerContact;
use App\Models\SmtpSetting;
use Illuminate\Contracts\Mail\Mailer as MailerContract;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Throwable;

/**
 * Sends email through the company's active SMTP account, falling back to the
 * mailer configured in .env when the company has none.
 */
class MailService
{
    public const TIMEOUT_SECONDS = 15;

    /**
     * Push the email onto the queue. The SMTP account is resolved when the job
     * runs, so switching accounts applies to emails still waiting in the queue.
     *
     * Returns false when the email could not be sent. On the sync queue the job
     * runs inside the request, and a broken mail setup must not fail whatever
     * triggered the email; the failure is already in the mail log.
     */
    public function queue(Mailable $mailable, string|array $to, ?int $companyId = null): bool
    {
        Log::channel('mail')->info('Email queued', [
            'mailable' => class_basename($mailable),
            'to' => $to,
            'company_id' => $companyId,
        ]);

        try {
            SendMailJob::dispatch($mailable, $to, $companyId);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    public function sendNow(Mailable $mailable, string|array $to, ?int $companyId = null): void
    {
        $setting = $this->activeSetting($companyId);

        Log::channel('mail')->info('Sending email', [
            'mailable' => class_basename($mailable),
            'to' => $to,
            'company_id' => $companyId,
            // Which account actually carries it — the usual cause of "nothing arrived"
            'account' => $setting ? "{$setting->name} ({$setting->host})" : 'system default (.env)',
        ]);

        try {
            $mailer = $setting ? $this->mailerForSetting($setting) : Mail::mailer();
            $mailer->to($to)->send($mailable);

            Log::channel('mail')->info('Email sent', [
                'mailable' => class_basename($mailable),
                'to' => $to,
            ]);

            $this->recordDelivery($to, $companyId, null);
        } catch (Throwable $e) {
            $reason = $setting ? $this->friendlyError($e, $setting) : $e->getMessage();

            Log::channel('mail')->error('Email failed', [
                'mailable' => class_basename($mailable),
                'to' => $to,
                'company_id' => $companyId,
                'account' => $setting ? "{$setting->name} ({$setting->host})" : 'system default (.env)',
                'reason' => $reason,
                'error' => $e->getMessage(),
            ]);

            $this->recordDelivery($to, $companyId, $reason);

            throw $e;
        }
    }

    /**
     * Stamp the outcome of a send onto any person at a customer who holds that
     * address, so "does this address actually exist?" is answerable from the
     * People tab instead of only from storage/logs/mail-*.log.
     *
     * This lives here because sendNow is the one place a real send happens, so it
     * covers the sync queue and a worker alike. It is best-effort by design: a
     * problem writing the status must never turn a delivered email into an
     * exception, nor stop the rethrow that drives the retry.
     *
     * Note this records the *transport* outcome. A server that accepts a message
     * and bounces it asynchronously still looks like 'sent' here — catching that
     * needs webhook feedback from the provider, which is a separate piece of work.
     */
    private function recordDelivery(string|array $to, ?int $companyId, ?string $failureReason): void
    {
        try {
            $addresses = collect((array) $to)
                ->map(fn ($address) => is_string($address) ? strtolower(trim($address)) : null)
                ->filter()
                ->unique()
                ->all();

            if ($addresses === []) {
                return;
            }

            // withoutGlobalScope('company'): that scope reads a request-scoped config
            // value, so leaving it on would silently filter here on the sync queue and
            // not in a worker. The company is filtered explicitly instead, so this
            // behaves the same either way.
            CustomerContact::query()
                ->withoutGlobalScope('company')
                ->whereIn('email', $addresses)
                ->when($companyId !== null, fn ($query) => $query->where('company_id', $companyId))
                ->update([
                    'email_status' => $failureReason === null ? 'sent' : 'failed',
                    'email_status_at' => now(),
                    'email_status_reason' => $failureReason ? Str::limit($failureReason, 480) : null,
                ]);
        } catch (Throwable $e) {
            Log::channel('mail')->warning('Could not record email delivery status', [
                'to' => $to,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function activeSetting(?int $companyId): ?SmtpSetting
    {
        $setting = SmtpSetting::forCompany($companyId)->active()->first();

        // A company with no account of its own falls back to the platform account
        // the super admin configured, and only then to the mailer in .env
        if (! $setting && $companyId !== null) {
            $setting = SmtpSetting::forCompany(null)->active()->first();
        }

        return $setting;
    }

    public function mailerFor(?int $companyId): MailerContract
    {
        $setting = $this->activeSetting($companyId);

        return $setting ? $this->mailerForSetting($setting) : Mail::mailer();
    }

    public function mailerForSetting(SmtpSetting $setting): Mailer
    {
        // SSL means implicit TLS; otherwise Symfony upgrades via STARTTLS when the server offers it
        $transport = new EsmtpTransport(
            $setting->host,
            $setting->port,
            $setting->encryption === 'ssl' ? true : null
        );
        $transport->setUsername($setting->username);
        $transport->setPassword($setting->password);

        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout(self::TIMEOUT_SECONDS);
        }

        $mailer = new Mailer('smtp-setting-' . ($setting->id ?? 'draft'), app('view'), $transport, app('events'));
        $mailer->alwaysFrom($setting->from_address, $setting->from_name ?: config('mail.from.name'));

        return $mailer;
    }

    /**
     * Send a test email right away so the user gets instant feedback.
     * Returns null on success, or a human-readable reason on failure.
     */
    public function sendTest(SmtpSetting $setting, string $to): ?string
    {
        $error = null;

        try {
            $this->mailerForSetting($setting)->to($to)->send(new SmtpTestMail(
                fromAddress: $setting->from_address,
                providerLabel: $setting->provider_label,
                host: $setting->host,
                brandName: $setting->from_name ?: config('app.name'),
            ));
        } catch (Throwable $e) {
            Log::channel('mail')->warning('SMTP test email failed', [
                'smtp_setting_id' => $setting->id,
                'host'            => $setting->host,
                'port'            => $setting->port,
                'error'           => $e->getMessage(),
            ]);
            $error = $this->friendlyError($e, $setting);
        }

        if ($setting->exists) {
            $setting->recordTestResult($error === null, $error);
        }

        return $error;
    }

    /**
     * Translate transport exceptions into something a non-technical user can act on.
     */
    public function friendlyError(Throwable $e, SmtpSetting $setting): string
    {
        $message = $e->getMessage();
        $lower = Str::lower($message);
        $meta = $setting->providerMeta();

        if (Str::contains($lower, ['535', '534', 'authenticat', 'username and password not accepted', 'invalid credentials', 'failed to authenticate'])) {
            $hint = in_array($meta['password_label'], ['App password', 'API key', 'API token'], true)
                ? " {$meta['label']} requires an {$meta['password_label']} here, not your normal login password."
                : ' Double-check the email address and password.';

            return 'The email server rejected the username or password.' . $hint;
        }

        if (Str::contains($lower, ['getaddrinfo', 'name or service not known', 'no such host', 'php_network_getaddresses'])) {
            return "We couldn't find the server \"{$setting->host}\". Check the server address for typos.";
        }

        if (Str::contains($lower, ['ssl', 'tls', 'crypto', 'certificate', 'wrong version number'])) {
            return 'A secure connection could not be established. Try switching encryption: TLS normally uses port 587 and SSL uses port 465.';
        }

        if (Str::contains($lower, ['connection could not be established', 'connection refused', 'timed out', 'timeout', 'unable to connect'])) {
            return "Couldn't connect to {$setting->host} on port {$setting->port}. Check the server address and port. Some hosting providers also block outgoing email ports.";
        }

        // Checked before the generic 550 branch below: a 550 about the RECIPIENT
        // used to be reported as a problem with the sending account, which sent
        // people to the SMTP settings when the real fault was the address.
        if (Str::contains($lower, ['5.1.1', '5.1.10', 'user unknown', 'unknown user', 'no such user', 'recipient address rejected', 'mailbox unavailable', 'mailbox not found', 'does not exist', 'invalid recipient', 'recipient not found', 'undeliverable'])) {
            return 'The receiving mail server says this address does not exist. Check the spelling of the email address.';
        }

        if (Str::contains($lower, ['550', '553', '554', 'sender', 'not owned', 'not allowed to send', 'relay'])) {
            return "The server refused to send from {$setting->from_address}. Make sure this address belongs to (or is verified for) the account you signed in with.";
        }

        return 'The email could not be sent: ' . Str::limit($message, 200);
    }
}
