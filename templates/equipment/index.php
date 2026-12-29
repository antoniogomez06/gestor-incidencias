<?php

use App\Domain\Equipment;
use App\View;

/** @var array $filters @var array $equipment @var array $customers @var App\Domain\User $user */
?>
<div class="title-row">
  <h1>Equipos</h1>
  <?php if ($user->isStaff()): ?><a class="button" href="/equipos/nuevo">Nuevo equipo</a><?php endif ?>
</div>

<form class="filters" method="get" action="/equipos" data-autosubmit>
  <label>Buscar <input type="search" name="buscar" value="<?= View::e($filters['text']) ?>" placeholder="Modelo, serie, nombre o persona"></label>
  <label>Estado
    <select name="estado"><option value="">Todos menos retirados</option>
      <?php foreach (Equipment::STATUSES as $key => $label): ?><option value="<?= $key ?>"<?= $key === $filters['status'] ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?>
    </select>
  </label>
  <?php if ($user->isStaff()): ?>
    <label>Cliente
      <select name="cliente"><option value="">Todos</option>
        <?php foreach ($customers as $id => $name): ?><option value="<?= $id ?>"<?= $id === $filters['customer'] ? ' selected' : '' ?>><?= View::e($name) ?></option><?php endforeach ?>
      </select>
    </label>
  <?php endif ?>
  <button class="plain">Filtrar</button>
</form>

<?php if ($equipment === []): ?>
  <p class="sheet empty">No hay ningún equipo así.</p>
<?php else: ?>
  <table class="list">
    <thead><tr><th>Equipo</th><th>Tipo</th><th>N.º de serie</th><th>Lo tiene</th><th>Estado</th></tr></thead>
    <tbody>
      <?php foreach ($equipment as $e): ?>
        <tr class="<?= $e['status'] === 'repair' ? 'waiting' : '' ?>">
          <td class="what"><a href="/equipos/<?= $e['id'] ?>"><?= View::e("{$e['brand']} {$e['model']}") ?></a><small><?= View::e($e['customer']) ?></small></td>
          <td><?= Equipment::KINDS[$e['kind']] ?></td>
          <td><?= View::e($e['serial']) ?></td>
          <td><?= View::e($e['person']) ?></td>
          <td><?= Equipment::STATUSES[$e['status']] ?></td>
        </tr>
      <?php endforeach ?>
    </tbody>
  </table>
<?php endif ?>
