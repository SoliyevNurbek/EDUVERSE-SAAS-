<?php

namespace App\Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Telegramga ulanmagan foydalanuvchiga bildirishnoma nusxasi (navbat orqali). */
class NotificationMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $body,
        public readonly string $sender,
    ) {
        $this->afterCommit(); // chaqiruvchi tranzaksiyasi bekor bo'lsa email ketmaydi
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->sender} — yangi xabar");
    }

    public function content(): Content
    {
        $sender = e($this->sender);
        $body = nl2br(e($this->body));
        $url = e(rtrim((string) config('eduverse.frontend_url'), '/').'/kabinet');

        return new Content(htmlString: <<<HTML
            <div style="background:#f7f3ea;padding:40px 16px;font-family:Georgia,'Times New Roman',serif">
              <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e7dfcc;border-radius:16px;padding:32px;color:#141a2e">
                <p style="margin:0 0 8px;letter-spacing:4px;font-size:12px;color:#b08a3e">EDUVERSE</p>
                <h1 style="margin:0 0 18px;font-size:22px;font-weight:normal">{$sender}</h1>
                <p style="margin:0 0 24px;font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#2b3045">{$body}</p>
                <a href="{$url}" style="display:inline-block;background:#141a2e;color:#f3d48b;text-decoration:none;font-family:Arial,sans-serif;font-size:14px;padding:11px 22px;border-radius:999px">Kabinetni ochish</a>
                <p style="margin:24px 0 0;font-family:Arial,sans-serif;font-size:12px;color:#8a8576">Xabarlarni Telegramda olishni xohlasangiz, kabinetingizda «Botga ulanish» tugmasini bosing — shunda email yuborilmaydi.</p>
              </div>
            </div>
            HTML);
    }
}
