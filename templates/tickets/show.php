<?php

use App\Domain\Equipment;
use App\Domain\Tickets;
use App\View;

/** @var array $ticket @var array $events @var array $technicians @var App\Domain\User $user @var string $csrf @var DateTimeImmutable $now */
[$class, $deadline] = View::deadline($ticket, $now);
$url = "/incidencias/{$ticket['id']}";
$hidden = '<input type="hidden" name="csrf" value="' . $csrf . '">';
$actions = [
    'in_progress' => match ($ticket['status']) { 'resolved' => 'Reabrir', 'waiting' => 'Seguir con ella', default => 'Empezar' },
    'waiting' => 'Esperar al cliente',
    'resolved' => 'Marcar como resuelta',
    'closed' => 'Cerrar',
];
// Al cliente solo se le ofrece lo que puede hacer: cerrar, reabrir o decir que ya ha contestado.
$next = array_filter(
    Tickets::nextStatuses($ticket['status']),
    static fn (string $s): bool => $user->isStaff() || $ticket['status'] === 'resolved' || ($ticket['status'] === 'waiting' && $s === 'in_progress'),
);
?>
<p class="crumb"><a href="/incidencias">Incidencias</a></p>
<article class="job sheet <?= $class ?>">
  <header>
    <p class="job-number">N.º <?= $ticket['id'] ?></p>
    <h1><?= View::e($ticket['title']) ?></h1>
    <p class="job-deadline"><strong><?= Tickets::STATUSES[$ticket['status']] ?></strong> <span><?= $deadline ?></span></p>
  </header>

  <div class="job-body">
    <section>
      <p class="said-by"><?= View::e($ticket['author']) ?>, <?= View::dateTime($ticket['created_at']) ?></p>
      <p><?= View::text($ticket['description']) ?></p>

      <ol class="events">
        <?php foreach ($events as $event): ?>
          <?php if (in_array($event['kind'], ['comment', 'note'], true)): ?>
            <li class="<?= $event['kind'] ?>">
              <p class="said-by"><?= View::e($event['author']) ?>, <?= View::dateTime($event['created_at']) ?><?= $event['kind'] === 'note' ? '. <b>Nota interna</b>' : '' ?></p>
              <p><?= View::text($event['body']) ?></p>
            </li>
          <?php else: ?>
            <li class="change"><?= View::e($event['author']) ?> <?= View::e(View::event($event)) ?>, <?= View::dateTime($event['created_at']) ?></li>
          <?php endif ?>
        <?php endforeach ?>
      </ol>

      <?php if ($ticket['status'] !== 'closed'): ?>
        <form method="post" action="<?= $url ?>/comentarios" class="stack">
          <?= $hidden ?>
          <label>Comentario <textarea name="texto" rows="4" required maxlength="5000"></textarea></label>
          <?php if ($user->isStaff()): ?>
            <label class="check"><input type="checkbox" name="interna" value="1"> Nota interna, el cliente no la ve</label>
          <?php endif ?>
          <button>Enviar</button>
        </form>
      <?php endif ?>
    </section>

    <aside>
      <?php if ($next !== []): ?>
        <form method="post" action="<?= $url ?>/estado" class="actions">
          <?= $hidden ?>
          <?php foreach ($next as $i => $status): ?>
            <button name="estado" value="<?= $status ?>" class="<?= $status === 'resolved' ? '' : 'plain' ?>"><?= $actions[$status] ?></button>
          <?php endforeach ?>
        </form>
      <?php endif ?>

      <dl>
        <dt>Cliente</dt><dd><?= View::e($ticket['customer']) ?></dd>
        <?php if ($ticket['equipment'] !== null): ?>
          <dt>Equipo</dt>
          <dd><a href="/equipos/<?= $ticket['equipment_id'] ?>"><?= View::e($ticket['equipment']) ?></a><br><?= Equipment::KINDS[$ticket['equipment_kind']] ?>, <?= View::e($ticket['serial']) ?></dd>
        <?php endif ?>
        <dt>Técnico</dt><dd><?= View::e($ticket['technician'] ?? 'Sin asignar') ?></dd>
        <dt>Prioridad</dt><dd><?= Tickets::PRIORITIES[$ticket['priority']] ?></dd>
        <dt>Vence</dt><dd><?= View::dateTime($ticket['due_at']) ?></dd>
      </dl>

      <?php if ($user->isStaff() && !in_array($ticket['status'], ['resolved', 'closed'], true)): ?>
        <?php if ($ticket['assigned_to'] === null): ?>
          <form method="post" action="<?= $url ?>/asumir"><?= $hidden ?><button class="plain">Me la quedo</button></form>
        <?php endif ?>
        <form method="post" action="<?= $url ?>/asignar" class="inline"><?= $hidden ?>
          <label>Asignar a
            <select name="tecnico">
              <?php foreach ($technicians as $id => $name): ?><option value="<?= $id ?>"<?= $id === $ticket['assigned_to'] ? ' selected' : '' ?>><?= View::e($name) ?></option><?php endforeach ?>
            </select>
          </label>
          <button class="plain">Asignar</button>
        </form>
        <form method="post" action="<?= $url ?>/prioridad" class="inline"><?= $hidden ?>
          <label>Prioridad
            <select name="prioridad">
              <?php foreach (Tickets::PRIORITIES as $key => $label): ?><option value="<?= $key ?>"<?= $key === $ticket['priority'] ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?>
            </select>
          </label>
          <button class="plain">Cambiar</button>
        </form>
      <?php endif ?>
    </aside>
  </div>
</article>
