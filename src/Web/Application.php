<?php

declare(strict_types=1);

namespace ListingBridge\Web;

use ListingBridge\Container;
use ListingBridge\Support\Data;
use ListingBridge\Support\NotFound;
use ListingBridge\Support\UserError;

/** Routes a request to the right action. Signing in is handled by Apache. */
final readonly class Application
{
    public function __construct(
        private Container $container,
        private string $csrfToken,
        private string $templateDirectory,
    ) {
    }

    public function handle(Request $request): Response
    {
        if ($request->method === 'POST' && !hash_equals($this->csrfToken, $request->csrfToken)) {
            return Response::error('Your session has expired. Reload the page.', 403);
        }

        try {
            return $this->route($request);
        } catch (NotFound $error) {
            return Response::error($error->getMessage(), 404);
        } catch (UserError $error) {
            return Response::error($error->getMessage(), 422);
        }
    }

    private function route(Request $request): Response
    {
        $route = "{$request->method} {$request->path}";

        if ($route === 'GET /') {
            return Response::html($this->render('status.php', [
                'listings' => $this->container->overview()->all(),
                'csrfToken' => $this->csrfToken,
            ]));
        }
        if ($route === 'GET /api/listings') {
            return $this->listings();
        }
        if (preg_match('#^POST /api/products/([^/]+)/stock\z#', $route, $match) === 1) {
            $this->container->changeStock()->set(rawurldecode($match[1]), self::quantityFrom($request->body));

            return $this->listings();
        }
        if (preg_match('#^POST /api/listings/(\d{1,9})/retry\z#', $route, $match) === 1) {
            $this->container->queue->retryParked((int) $match[1]);

            return $this->listings();
        }

        return Response::error('Page not found.', 404);
    }

    private function listings(): Response
    {
        return Response::json(['listings' => $this->container->overview()->all()]);
    }

    private static function quantityFrom(string $body): int
    {
        try {
            return Data::fromJson($body)->int('quantity');
        } catch (\UnexpectedValueException) {
            throw new UserError('Stock must be a whole number.');
        }
    }

    /** @param array<string, mixed> $variables available in the template by name */
    private function render(string $template, array $variables): string
    {
        $escape = static fn(int|string|null $value): string
            => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        extract($variables, EXTR_SKIP);
        ob_start();
        require "{$this->templateDirectory}/$template";

        return (string) ob_get_clean();
    }
}
