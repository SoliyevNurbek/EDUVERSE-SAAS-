<?php

namespace App\Modules\Identity\Mail;

use App\Modules\Identity\Models\EmailVerification;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EmailCodeMail extends Mailable
{
    public function __construct(public readonly string $code, public readonly string $purpose) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->purpose === EmailVerification::PURPOSE_RESET
            ? 'EDUVERSE — parolni tiklash kodi'
            : 'EDUVERSE — emailni tasdiqlash kodi');
    }

    public function content(): Content
    {
        $title = $this->purpose === EmailVerification::PURPOSE_RESET ? 'Parolni tiklash' : 'Emailingizni tasdiqlang';
        $ttl = (int) config('eduverse.auth.code_ttl_minutes');
        $code = e($this->code);

        return new Content(htmlString: <<<HTML
            <div style="background:#0b1020;padding:40px 16px;font-family:Georgia,'Times New Roman',serif">
              <div style="max-width:480px;margin:0 auto;background:#121a33;border:1px solid #2a3560;border-radius:16px;padding:36px;color:#e8e3d3">
                <p style="margin:0 0 8px;letter-spacing:4px;font-size:12px;color:#c9a35b">EDUVERSE</p>
                <h1 style="margin:0 0 16px;font-size:24px;font-weight:normal">{$title}</h1>
                <p style="margin:0 0 24px;font-family:Arial,sans-serif;font-size:14px;color:#b9b4a6">Quyidagi kodni saytga kiriting. Kod {$ttl} daqiqa amal qiladi.</p>
                <p style="margin:0 0 24px;font-size:36px;letter-spacing:10px;color:#f3d48b;font-family:'Courier New',monospace">{$code}</p>
                <p style="margin:0;font-family:Arial,sans-serif;font-size:12px;color:#8a8576">Agar bu so'rovni siz yubormagan bo'lsangiz, xatni e'tiborsiz qoldiring. Kodni hech kimga bermang.</p>
              </div>
            </div>
            HTML);
    }
}
