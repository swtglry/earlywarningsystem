<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class HighRiskDigestMail extends Mailable
{
    public function __construct(public array $data, public string $penerima)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "EWS Kehadiran: {$this->data['jumlah']} siswa berisiko tinggi ({$this->data['tanggal_ref']})"
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.high-risk-digest');
    }
}
