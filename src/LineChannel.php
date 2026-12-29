<?php

namespace LeoChien\LaravelNotificationChannelLine;

use Exception;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Response;
use Illuminate\Notifications\Notification;
use LeoChien\LaravelNotificationChannelLine\Exceptions\CouldNotSendNotification;

class LineChannel
{
    /** @var \LeoChien\LaravelNotificationChannelLine\Line The HTTP client instance. */
    private $line;

    public function __construct(Line $line)
    {
        $this->line = $line;
    }

    public function setToken(string $token): void
    {
        $this->line->setToken($token);
    }

    /**
     * Send the given notification.
     *
     * @param  mixed  $notifiable
     * @param  \Illuminate\Notifications\Notification  $notification
     *
     * @throws \LeoChien\LaravelNotificationChannelLine\Exceptions\CouldNotSendNotification
     */
    public function send($notifiable, Notification $notification)
    {
        /** @var \LeoChien\LaravelNotificationChannelLine\LineMessage $message */
        $message = $notification->toLine($notifiable);

        $to = $message->getTo() ?: $notifiable->routeNotificationFor('line');
        if ($to === null) {
            return null;
        }

        // The channel instance is reused, so a per-message token must not change the shared client.
        $line = $message->getFrom() ? (clone $this->line)->setToken($message->getFrom()) : $this->line;

        try {
            $response = $this->sendMessage($line, $to, $message);
        } catch (ClientException $exception) {
            throw CouldNotSendNotification::lineRespondedWithAnError($exception);
        } catch (Exception $exception) {
            throw CouldNotSendNotification::couldNotCommunicateWithLine($exception);
        }

        return $response instanceof Response ? json_decode($response->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR) : $response;
    }

    /**
     * @param  \LeoChien\LaravelNotificationChannelLine\Line  $line
     * @param  string  $to
     * @param  \LeoChien\LaravelNotificationChannelLine\LINEMessage  $message
     * @return void
     */
    private function sendMessage(Line $line, string $to, LineMessage $message): void
    {
        $line->sendMessage($to, $message->toArray());
    }
}
