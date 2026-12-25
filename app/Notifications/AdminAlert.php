<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To each admin: a payment, refund or booking change (decided 2026-12-26).
 * Written by App\Actions\Notifications\AlertAdmins. The facts are those of
 * the moment it happened; the queued job is encrypted (customer contacts).
 */
final class AdminAlert extends CustomerNotification implements ShouldBeEncrypted
{
    /**
     * @param  array<string, string>  $rows  label => value, plain text
     */
    public function __construct(
        public readonly Model $about,
        public readonly string $heading,
        public readonly string $intro,
        public readonly array $rows,
        public readonly string $url,
    ) {
        parent::__construct();
    }

    public static function type(): string
    {
        return 'admin_alert';
    }

    public static function label(): string
    {
        return 'Payment and booking alert (admins)';
    }

    public function subject(): Model
    {
        return $this->about;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = array_filter([$this->rows['Booked'] ?? null, $this->rows['Order'] ?? null]);

        return (new MailMessage)
            ->subject($this->heading.($what === [] ? '' : ': '.implode(', ', $what)))
            ->markdown('mail.admin-alert', ['heading' => $this->heading, 'intro' => $this->intro, 'rows' => $this->rows, 'url' => $this->url]);
    }
}
