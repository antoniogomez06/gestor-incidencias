<?php

use App\Domain\Tickets;
use App\View;

/** @var array $customers @var array $equipment @var ?int $selected @var App\Domain\User $user @var string $csrf */
$chosen = null;
foreach ($equipment as $e) {
    $chosen = $e['id'] === $selected ? $e['customer_id'] : $chosen;
}
?>
<h1>Nueva incidencia</h1>
<form method="post" action="/incidencias" class="sheet stack narrow">
  <input type="hidden" name="csrf" value="<?= $csrf ?>">
  <?php if ($user->isStaff()): ?>
    <label>Cliente
      <select name="cliente" required data-filters="equipo">
        <option value="">Elige uno</option>
        <?php foreach ($customers as $id => $name): ?>
          <option value="<?= $id ?>"<?= $id === $chosen ? ' selected' : '' ?>><?= View::e($name) ?></option>
        <?php endforeach ?>
      </select>
    </label>
  <?php endif ?>
  <label>Equipo
    <select name="equipo" id="equipo">
      <option value="">Ninguno o no lo sé</option>
      <?php foreach ($equipment as $e): ?>
        <option value="<?= $e['id'] ?>" data-customer="<?= $e['customer_id'] ?>"<?= $e['id'] === $selected ? ' selected' : '' ?>><?= View::e(($e['person'] === null ? '' : "{$e['person']}: ") . "{$e['brand']} {$e['model']} ({$e['serial']})") ?></option>
      <?php endforeach ?>
    </select>
  </label>
  <label>Título <input name="titulo" required maxlength="140" placeholder="No imprime desde la oficina de arriba"></label>
  <label>Qué pasa y desde cuándo <textarea name="descripcion" required maxlength="5000" rows="6"></textarea></label>
  <fieldset class="choices">
    <legend>Prioridad</legend>
    <?php foreach (Tickets::PRIORITIES as $key => $label): ?>
      <label><input type="radio" name="prioridad" value="<?= $key ?>"<?= $key === 'normal' ? ' checked' : '' ?>> <?= $label ?> <small><?= Tickets::HOURS[$key] ?> h de oficina</small></label>
    <?php endforeach ?>
  </fieldset>
  <button>Abrir incidencia</button>
</form>
