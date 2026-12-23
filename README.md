# Vaartix PHP SDK

[![Packagist](https://img.shields.io/packagist/v/vaartix/vaartix-php)](https://packagist.org/packages/vaartix/vaartix-php) [![CI](https://github.com/vaartix-mail/vaartix-php/actions/workflows/ci.yml/badge.svg)](https://github.com/vaartix-mail/vaartix-php/actions/workflows/ci.yml) [![License](https://img.shields.io/badge/license-MIT-blue)](https://github.com/vaartix-mail/vaartix-php/blob/main/LICENSE)

Official PHP SDK for [Vaartix](https://vaartix.com), the email API for Indian developers.

> Create a free account at [app.vaartix.com](https://app.vaartix.com): 5,000 emails a month on the free plan.

```sh
composer require vaartix/vaartix-php
```

PHP 8.1 or newer, with the standard `curl` and `json` extensions. No other dependencies.

## Send an email

```php
use Vaartix\Vaartix;

$vaartix = new Vaartix(); // reads the VAARTIX_API_KEY environment variable

$email = $vaartix->emails->send([
    'from' => 'Acme <onboarding@acme.in>',
    'to' => ['priya@example.com'],
    'subject' => 'Hello from Vaartix',
    'html' => '<strong>It works!</strong>',
]);

echo $email['id']; // em_...
```

Keys can be `snake_case` (`reply_to`, `scheduled_at`) or the API's camelCase (`replyTo`,
`scheduledAt`). Responses are the API's JSON as arrays, exactly as in the
[API reference](https://vaartix.com/docs/).

```php
// Retry safely: the same key within 24 hours returns the first email instead of sending twice.
$vaartix->emails->send($email, idempotencyKey: "welcome-{$user->id}");

// Send later (up to 30 days ahead), and cancel if plans change.
$scheduled = $vaartix->emails->send([...$email, 'scheduled_at' => '2026-11-01T09:00:00+05:30']);
$vaartix->emails->cancel($scheduled['id']);

// Up to 100 emails in one request.
$vaartix->batch->send([$email1, $email2]);

// Look up an email and its delivery events, or list recent bounces.
$vaartix->emails->get('em_...');
$vaartix->emails->list(['status' => 'bounced', 'days' => 7]);

// Filter by tag ('name' or 'name:value'), sending domain and date range ('since' inclusive,
// 'until' exclusive; 'YYYY-MM-DD', an ISO 8601 time with a zone, or a DateTimeInterface).
// Page with 'before' => <last email ID>, passing the same filters again.
$page = $vaartix->emails->list(['tag' => 'plan:pro', 'since' => '2026-11-01']);
$older = $vaartix->emails->list(['tag' => 'plan:pro', 'since' => '2026-11-01', 'before' => end($page['data'])['id']]);

// Try it without a domain: test addresses simulate delivery, bounces and complaints.
$vaartix->emails->send([
    'from' => 'onboarding@test.vaartix.com',
    'to' => 'delivered@test.vaartix.com',
    'subject' => 'Hello',
    'text' => 'It works!',
]);
```

## Errors

API and network errors throw `Vaartix\Exceptions\VaartixException`:

```php
use Vaartix\Exceptions\VaartixException;

try {
    $vaartix->emails->send($email);
} catch (VaartixException $e) {
    echo $e->type, ' ', $e->statusCode, ' ', $e->getMessage(); // e.g. rate_limited 429 Too many requests...
}
```

`$e->type` is a stable code; the full list is in [Errors](https://vaartix.com/docs/concepts/errors/).
Network failures have `type === 'network_error'` and `statusCode === null`.

## Laravel

Laravel 12 or newer. The package registers a `vaartix` mail driver automatically, so Laravel's `Mail` facade,
Mailables, notifications and queued mail all go through Vaartix.

```php
// .env
MAIL_MAILER=vaartix
MAIL_FROM_ADDRESS=noreply@acme.in   # on a domain verified in Vaartix
VAARTIX_API_KEY=vx_live_...
VAARTIX_WEBHOOK_SECRET=whsec_...

// config/services.php
'vaartix' => [
    'key' => env('VAARTIX_API_KEY'),
    'webhook_secret' => env('VAARTIX_WEBHOOK_SECRET'),
],

// config/mail.php, inside 'mailers'
'vaartix' => [
    'transport' => 'vaartix',
],
```

That's all. Existing code keeps working:

```php
Mail::to($user)->send(new OrderConfirmed($order));
```

Laravel's `->tag('welcome')` and `->metadata('order_id', 42)` become Vaartix tags, so you can
filter by them in the dashboard. `SentMessage::getMessageId()` returns the Vaartix email ID.

To call the API directly, inject the client; it's registered as a singleton from
`services.vaartix.key`:

```php
public function store(Request $request, \Vaartix\Vaartix $vaartix)
{
    $vaartix->emails->send([
        'from' => 'Acme <orders@acme.in>',
        'to' => $request->user()->email,
        'subject' => 'Your order is confirmed',
        'html' => view('emails.order-confirmed', ['order' => $order])->render(),
    ], idempotencyKey: "order-confirmed-{$order->id}");
}
```

**Symfony:** set the DSN and register the transport factory once.

```dotenv
# .env.local
MAILER_DSN=vaartix+api://vx_your_api_key@default
```

```yaml
# config/services.yaml
services:
    Vaartix\Symfony\VaartixTransportFactory:
        parent: mailer.transport_factory.abstract
        tags: ['mailer.transport_factory']
```

`default` means https://api.vaartix.com. Add `?timeout=10` to change the request timeout
(seconds). If your key contains characters like `+` or `/`, URL-encode them in the DSN.

Without the framework, build the transport from the same DSN:

```php
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Vaartix\Symfony\VaartixTransportFactory;

$mailer = new Mailer((new Transport([new VaartixTransportFactory()]))->fromString('vaartix+api://vx_your_api_key@default'));
```

Or directly: `new Mailer(new Vaartix\Laravel\VaartixTransport(new Vaartix\Vaartix()))`.

## Open and click tracking

Tracking is off unless you turn it on, for a whole domain or for one email. Only HTML emails are
tracked. Keep click tracking off for password-reset, magic-link and OTP emails.

```php
// Default for every email from a domain (needs a full-access key from an owner or admin).
// $domainId is the domain's ID from the dashboard or the API.
$vaartix->domains->update($domainId, ['open_tracking' => true, 'click_tracking' => true]);

// Override for one email
$vaartix->emails->send([
    'from' => 'Acme <orders@acme.in>',
    'to' => 'priya@example.com',
    'subject' => 'Your order has shipped',
    'html' => '<p>Track it <a href="https://acme.in/orders/123">here</a></p>',
    'tracking' => ['opens' => true, 'clicks' => true],
]);
```

In Laravel or Symfony, add the same header the SMTP relay uses:

```php
// Laravel Mailable
public function headers(): \Illuminate\Mail\Mailables\Headers
{
    return new \Illuminate\Mail\Mailables\Headers(text: ['X-Vaartix-Tracking' => 'opens=on, clicks=off']);
}
```

## Webhooks

Check that a webhook request really came from Vaartix before trusting it. Pass the **raw** body.

```php
use Vaartix\Webhook;
use Vaartix\WebhookEvent;
use Vaartix\Exceptions\WebhookVerificationException;

// Plain PHP
try {
    $event = Webhook::verify(file_get_contents('php://input'), getallheaders(), getenv('VAARTIX_WEBHOOK_SECRET'));
} catch (WebhookVerificationException $e) {
    http_response_code(400);
    exit;
}

// Laravel (exclude this route from CSRF protection)
Route::post('/webhooks/vaartix', function (Request $request) {
    try {
        $event = Webhook::verify($request->getContent(), $request->headers->all(), config('services.vaartix.webhook_secret'));
    } catch (WebhookVerificationException $e) {
        abort(400);
    }
    if ($event['type'] === WebhookEvent::BOUNCED) {
        // stop emailing $event['data']['recipient']
    }
    if ($event['type'] === WebhookEvent::CLICKED && ! $event['data']['details']['machine']) {
        // a person clicked $event['data']['details']['link']
    }
    return response()->noContent();
});
```

`Vaartix\WebhookEvent` has a constant for every event type, and `WebhookEvent::ALL` lists them.
Endpoints receive `email.opened` and `email.clicked` only if they subscribe to them. Their
`details` include `machine`, which is `true` when the open or click was most likely not a person
(an image proxy, Apple Mail Privacy Protection or a link scanner), with the reason in
`machineReason`. Clicks also have `link` and `linkIndex`.

Signatures follow the [Standard Webhooks](https://www.standardwebhooks.com) spec. Manage endpoints
with `$vaartix->webhooks->create()`, `list()`, `get()`, `update()`, `remove()`, `rotateSecret()`,
`deliveries()` and `retryDelivery()`.

## Docs

Full API reference and guides: [vaartix.com/docs](https://vaartix.com/docs/).

## Contributing and security

Issues and pull requests are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). Please report
security problems privately as described in [SECURITY.md](SECURITY.md).

## License

MIT
