<?php

use App\Domain\Equipment;
use App\Domain\Tickets;
use App\View;

/** @var array $item @var array $history @var array $tickets @var App\Domain\User $user @var string $csrf @var DateTimeImmutable $now */
$url = "/equipos/{$item['id']}";
$hidden = '<input type="hidden" name="csrf" value="' . $csrf . '">';
$today = $now->format('Y-m-d');
$expired = $item['warranty_until'] !== null && $item['warranty_until'] < $today;
$specs = array_filter([
    'Cliente' => $item['customer'],
    'Tipo' => Equipment::KINDS[$item['kind']],
    'N.º de serie' => $item['serial'],
    'Nombre en la red' => $item['hostname'],
    'Sistema' => $item['os'],
    'Procesador' => $item['cpu'],
    'Memoria' => $item['ram_gb'] === null ? null : "{$item['ram_gb']} GB",
    'Disco' => $item['disk_gb'] === null ? null : "{$item['disk_gb']} GB",
    'Comprado' => View::day($item['purchased_on']),
    'Garantía' => $item['warranty_until'] === null ? null : ($expired ? 'Acabó el ' : 'Hasta el ') . View::day($item['warranty_until']),
    'Último inventario' => $item['seen_at'] === null ? null : View::dateTime($item['seen_at']),
]);
?>
<p class="crumb"><a href="/equipos">Equipos</a></p>
<div class="title-row">
  <h1><?= View::e("{$item['brand']} {$item['model']}") ?></h1>
  <a class="button" href="/incidencias/nueva?equipo=<?= $item['id'] ?>">Abrir incidencia</a>
</div>

<div class="columns">
  <section class="sheet">
    <h2>Ficha</h2>
    <dl class="specs"><?php foreach ($specs as $name => $value): ?><dt><?= $name ?></dt><dd><?= View::e($value) ?></dd><?php endforeach ?></dl>
    <?php if ($user->isStaff()): ?><p><a href="<?= $url ?>/editar">Editar la ficha</a></p><?php endif ?>
  </section>

  <section class="sheet">
    <h2><?= Equipment::STATUSES[$item['status']] ?><?= $item['person'] === null ? '' : ': ' . View::e($item['person']) ?></h2>
    <?php if ($user->isStaff() && $item['person'] === null && $item['status'] === 'stock'): ?>
      <form method="post" action="<?= $url ?>/entregar" class="inline"><?= $hidden ?>
        <label>Entregar a <input name="persona" required maxlength="100"></label>
        <label>Fecha <input type="date" name="fecha" value="<?= $today ?>" required></label>
        <button>Entregar</button>
      </form>
    <?php elseif ($user->isStaff()): ?>
      <form method="post" action="<?= $url ?>/devolver" class="inline"><?= $hidden ?>
        <label><?= $item['person'] === null ? 'Cambiar a' : 'Lo devuelve y pasa a' ?>
          <select name="estado"><option value="stock">Almacén</option><option value="repair">Reparación</option><option value="retired">Retirado</option></select>
        </label>
        <label>Fecha <input type="date" name="fecha" value="<?= $today ?>" required></label>
        <button class="plain">Guardar</button>
      </form>
    <?php endif ?>

    <h3>Quién lo ha tenido</h3>
    <?php if ($history === []): ?><p class="soft">Nadie todavía.</p><?php endif ?>
    <ul class="plain-list">
      <?php foreach ($history as $h): ?><li><strong><?= View::e($h['person']) ?></strong> desde el <?= View::day($h['starts_on']) ?><?= $h['ends_on'] === null ? '' : ' hasta el ' . View::day($h['ends_on']) ?></li><?php endforeach ?>
    </ul>

    <h3>Incidencias</h3>
    <?php if ($tickets === []): ?><p class="soft">No ha dado ningún problema.</p><?php endif ?>
    <ul class="plain-list">
      <?php foreach ($tickets as $t): ?><li><a href="/incidencias/<?= $t['id'] ?>"><?= View::e($t['title']) ?></a> <span class="soft"><?= Tickets::STATUSES[$t['status']] ?>, <?= View::dateTime($t['created_at']) ?></span></li><?php endforeach ?>
    </ul>
  </section>
</div>
