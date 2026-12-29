<?php

declare(strict_types=1);

namespace App;

use App\Domain\User;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use DateTimeImmutable;

/** Lo que necesita cualquier página: la petición, quién la hace y cómo responder. */
final readonly class Context
{
    public function __construct(
        public Config $config,
        public Database $db,
        public Request $request,
        public Session $session,
        public ?User $user,
        public DateTimeImmutable $now,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function render(string $template, string $title, array $data = [], int $status = 200): Response
    {
        $shared = ['user' => $this->user, 'csrf' => $this->session->csrf(), 'now' => $this->now, 'config' => $this->config, 'path' => $this->request->path];
        $content = View::render($template, $data + $shared);
        $layout = View::render('layout', ['title' => $title, 'content' => $content, 'flash' => $this->session->takeFlash()] + $shared);

        return Response::html($layout, $status);
    }

    public function error(int $status, string $message): Response
    {
        return str_starts_with($this->request->path, '/api/')
            ? Response::json(['error' => $message], $status)
            : $this->render('error', $message, ['message' => $message], $status);
    }

    /** Guarda el mensaje y vuelve. Así, al recargar la página no se manda el formulario otra vez. */
    public function redirect(string $path, string $message = ''): Response
    {
        if ($message !== '') {
            $this->session->flash($message);
        }

        return Response::redirect($path);
    }

    /** Vuelve a la página que tenía el formulario, que se calcula aquí y no se toma del navegador. */
    public function back(string $message, bool $error = false): Response
    {
        $this->session->flash($message, $error);
        $path = $this->request->path;

        return Response::redirect(match (true) {
            preg_match('#^/(incidencias|equipos)/\d+#', $path, $match) === 1 => $match[0],
            $path === '/incidencias' => '/incidencias/nueva',
            $path === '/equipos' => '/equipos/nuevo',
            str_starts_with($path, '/clientes') => '/clientes',
            default => '/entrar',
        });
    }
}
