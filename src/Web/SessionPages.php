<?php

declare(strict_types=1);

namespace App\Web;

use App\Auth;
use App\Context;
use App\Http\Response;

final readonly class SessionPages
{
    public function __construct(private Context $page)
    {
    }

    public function form(): Response
    {
        return $this->page->user === null ? $this->page->render('login', 'Entrar') : Response::redirect('/incidencias');
    }

    public function logIn(): Response
    {
        $request = $this->page->request;
        $password = $request->body['password'] ?? '';
        $user = (new Auth($this->page->db, $this->page->now))
            ->attempt($request->text('email'), is_string($password) ? $password : '', $request->ip);
        $this->page->session->logIn($user->id);

        return Response::redirect('/incidencias');
    }

    public function logOut(): Response
    {
        $this->page->session->logOut();

        return Response::redirect('/entrar');
    }
}
