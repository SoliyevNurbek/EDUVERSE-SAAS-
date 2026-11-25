<?php

namespace App\Modules\Identity\Sms;

interface SmsSender
{
    public function send(string $phone, string $message): void;
}
