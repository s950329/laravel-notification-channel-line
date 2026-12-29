<?php

namespace LeoChien\LaravelNotificationChannelLine\Test;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use LeoChien\LaravelNotificationChannelLine\LineMessage;
use LeoChien\LaravelNotificationChannelLine\LineServiceProvider;
use Orchestra\Testbench\TestCase;

class LineChannelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [LineServiceProvider::class];
    }

    public function test_it_sends_a_notification_through_the_line_channel(): void
    {
        $requests = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{}')]));
        $stack->push(Middleware::history($requests));
        $this->app->instance(Client::class, new Client(['handler' => $stack]));
        config(['services.line_message_api.token' => 'config_token']);

        NotificationFacade::route('line', 'line_user_id')->notify(new class extends Notification
        {
            public function via($notifiable): array
            {
                return ['line'];
            }

            public function toLine($notifiable): LineMessage
            {
                return LineMessage::create('Hello');
            }
        });

        $this->assertCount(1, $requests);
        $request = $requests[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.line.me/v2/bot/message/push', (string) $request->getUri());
        $this->assertSame('Bearer config_token', $request->getHeaderLine('Authorization'));
        $this->assertSame([
            'messages' => [['type' => 'text', 'text' => 'Hello']],
            'to' => 'line_user_id',
        ], json_decode((string) $request->getBody(), true));
    }

    public function test_a_token_set_on_one_message_is_not_reused_for_the_next(): void
    {
        $requests = [];
        $stack = HandlerStack::create(new MockHandler([new Response(200), new Response(200)]));
        $stack->push(Middleware::history($requests));
        $this->app->instance(Client::class, new Client(['handler' => $stack]));
        config(['services.line_message_api.token' => 'config_token']);

        foreach ([LineMessage::create('Hello')->from('other_token'), LineMessage::create('Hello')] as $message) {
            NotificationFacade::route('line', 'line_user_id')->notify(new class($message) extends Notification
            {
                public function __construct(private LineMessage $message)
                {
                }

                public function via($notifiable): array
                {
                    return ['line'];
                }

                public function toLine($notifiable): LineMessage
                {
                    return $this->message;
                }
            });
        }

        $this->assertSame(['Bearer other_token', 'Bearer config_token'], array_map(
            static fn (array $entry) => $entry['request']->getHeaderLine('Authorization'),
            $requests,
        ));
    }
}
