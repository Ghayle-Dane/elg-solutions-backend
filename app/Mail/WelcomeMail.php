<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Stripe\Checkout\Session;

class WelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function build()
    {
        return $this->subject('Welcome to Your Outsourcing Portal!')
                    ->html('<h1>Welcome!</h1><p>Your payment was successful. Please <a href="http://localhost:3000/onboarding">complete onboarding</a>.</p>');
    }
}