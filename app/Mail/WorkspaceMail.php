<?php
namespace App\Mail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
class WorkspaceMail extends Mailable implements ShouldQueue {
 use Queueable, SerializesModels;
 public function __construct(public string $subjectLine, public string $heading, public string $bodyText, public ?string $actionUrl = null, public ?string $actionLabel = null) {}
 public function envelope(): Envelope { return new Envelope(subject: $this->subjectLine); }
 public function content(): Content { return new Content(view: 'emails.workspace'); }
}
