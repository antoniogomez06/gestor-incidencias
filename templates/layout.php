<?php

use App\View;

/** @var string $title @var string $content @var ?array $flash @var ?App\Domain\User $user @var string $csrf @var string $path */
$menu = ['/incidencias' => 'Incidencias', '/equipos' => 'Equipos'];
if ($user?->isManager()) {
    $menu += ['/informes' => 'Informes', '/clientes' => 'Clientes'];
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= View::e($title) ?></title>
  <link rel="icon" href="/assets/icono.svg" type="image/svg+xml">
  <link rel="preload" href="/assets/archivo.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="/assets/estilos.css">
  <script type="module" src="/assets/app.js"></script>
</head>
<body>
<?php if ($user !== null): ?>
  <header class="bar">
    <nav aria-label="Principal">
      <?php foreach ($menu as $href => $label): ?>
        <a href="<?= $href ?>"<?= str_starts_with($path, $href) ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach ?>
    </nav>
    <form method="post" action="/salir" class="who">
      <input type="hidden" name="csrf" value="<?= $csrf ?>">
      <span><?= View::e($user->name) ?></span>
      <button class="plain">Salir</button>
    </form>
  </header>
<?php endif ?>
  <main>
    <?php if ($flash !== null): ?>
      <p class="flash<?= $flash['error'] ? ' error' : '' ?>" role="<?= $flash['error'] ? 'alert' : 'status' ?>"><?= View::e($flash['text']) ?></p>
    <?php endif ?>
    <?= $content ?>
  </main>
</body>
</html>
