<?php

use App\Domain\Tickets;
use App\View;

/** @var array $filters @var array $tickets @var array $technicians @var array $customers @var App\Domain\User $user @var DateTimeImmutable $now */
$tabs = ['open' => 'Abiertas', 'overdue' => 'Fuera de plazo', 'waiting' => 'Esperando al cliente', 'resolved' => 'Resueltas', 'closed' => 'Cerradas'];
$option = static fn (string|int $value, string $label, string|int|null $selected): string
    => '<option value="' . View::e($value) . '"' . ((string) $value === (string) $selected ? ' selected' : '') . '>' . View::e($label) . '</option>';
?>
<div class="title-row">
  <h1>Incidencias</h1>
  <a class="button" href="/incidencias/nueva">Nueva incidencia</a>
</div>

<nav class="tabs" aria-label="Estado">
  <?php foreach ($tabs as $key => $label): ?>
    <a class="tab-<?= $key ?>" href="/incidencias?estado=<?= $key ?>"<?= $filters['status'] === $key ? ' aria-current="page"' : '' ?>><?= $label ?></a>
  <?php endforeach ?>
</nav>

<form class="filters" method="get" action="/incidencias" data-autosubmit>
  <input type="hidden" name="estado" value="<?= View::e($filters['status']) ?>">
  <label>Buscar <input type="search" name="buscar" value="<?= View::e($filters['text']) ?>" placeholder="Texto, número de serie o #número"></label>
  <label>Prioridad
    <select name="prioridad"><option value="">Todas</option><?php foreach (Tickets::PRIORITIES as $k => $v) { echo $option($k, $v, $filters['priority']); } ?></select>
  </label>
  <?php if ($user->isStaff()): ?>
    <label>Técnico
      <select name="tecnico"><option value="">Todos</option><?= $option('none', 'Sin asignar', $filters['technician']) ?><?php foreach ($technicians as $k => $v) { echo $option($k, $v, $filters['technician']); } ?></select>
    </label>
    <label>Cliente
      <select name="cliente"><option value="">Todos</option><?php foreach ($customers as $k => $v) { echo $option($k, $v, $filters['customer']); } ?></select>
    </label>
  <?php endif ?>
  <button class="plain">Filtrar</button>
</form>

<?php if ($tickets === []): ?>
  <p class="sheet empty">No hay ninguna incidencia así.</p>
<?php else: ?>
  <table class="list">
    <thead><tr><th class="num">N.º</th><th>Qué pasa</th><th>Prioridad</th><th>Técnico</th><th>Estado</th><th>Plazo</th></tr></thead>
    <tbody>
      <?php foreach ($tickets as $t): [$class, $deadline] = View::deadline($t, $now) ?>
        <tr class="<?= $class ?>">
          <td class="num"><?= $t['id'] ?></td>
          <td class="what">
            <a href="/incidencias/<?= $t['id'] ?>"><?= View::e($t['title']) ?></a>
            <small><?= View::e($t['customer']) ?><?= $t['equipment'] === null ? '' : ', ' . View::e($t['equipment']) ?></small>
          </td>
          <td class="priority <?= $t['priority'] ?>"><?= Tickets::PRIORITIES[$t['priority']] ?></td>
          <td><?= $t['technician'] === null ? '<span class="nobody">Sin asignar</span>' : View::e($t['technician']) ?></td>
          <td><?= Tickets::STATUSES[$t['status']] ?></td>
          <td class="deadline"><?= $deadline ?></td>
        </tr>
      <?php endforeach ?>
    </tbody>
  </table>
<?php endif ?>
