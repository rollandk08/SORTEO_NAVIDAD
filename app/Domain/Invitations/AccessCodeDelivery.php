<?php

namespace App\Domain\Invitations;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class AccessCodeDelivery
{
    public function send(string $email, string $code): bool
    {
        $mailer = config('mail.default');
        if ($mailer !== 'smtp' && ! ($mailer === 'array' && app()->environment('testing'))) {
            return false;
        }

        $url = route('home');
        $body = "Tu código privado para Christmas Secret Santa es: {$code}\n\n"
            ."Abre {$url}, elige tu nombre e introduce el código.\n"
            .'Conserva el código en privado. Podrás usarlo cuando el organizador abra el acceso.';

        try {
            return Mail::mailer($mailer)->raw($body, function (Message $message) use ($email): void {
                $message->to($email)->subject('Tu código privado para Christmas Secret Santa');
            }) !== null;
        } catch (Throwable) {
            // Transport errors may contain the message body or SMTP credentials.
            return false;
        }
    }
}
