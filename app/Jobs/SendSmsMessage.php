<?php

namespace App\Jobs;

use App\Services\Sms\Sender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** One SMS to its gateway. The sender decides whether it still needs sending, so running it twice is harmless. */
class SendSmsMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $messageId)
    {
    }

    public function handle(Sender $sender): void
    {
        $sender->deliver($this->messageId);
    }
}
