<section id="my-tasks" aria-labelledby="staff-tasks-heading" class="staff-tasks">
    <div class="staff-task-heading"><h2 id="staff-tasks-heading">My cleaning tasks</h2><a class="dashboard-secondary" href="dashboard.php">Refresh tasks</a></div>
    <?php if ($staffTasks !== null): ?>
        <?php
        $taskGroups = [
            'to-clean'=>['title'=>'To clean','tasks'=>[]],
            'in-progress'=>['title'=>'In progress','tasks'=>[]],
            'awaiting-inspection'=>['title'=>'Awaiting Admin inspection','tasks'=>[]],
            'other'=>['title'=>'Other assigned tasks','tasks'=>[]],
        ];
        foreach ($staffTasks as $item) {
            $group=match($item['housekeeping_Status_Name']) {
                'Assigned','Needs Recleaning'=>'to-clean',
                'In Progress'=>'in-progress',
                'Pending Verification'=>'awaiting-inspection',
                default=>'other',
            };
            $taskGroups[$group]['tasks'][]=$item;
        }
        ?>
        <?php foreach ($taskGroups as $groupID=>$group): if (!$group['tasks']) continue; ?>
        <section class="staff-task-group" aria-labelledby="staff-group-<?= authEscape($groupID) ?>">
            <div class="dashboard-section-heading"><h3 id="staff-group-<?= authEscape($groupID) ?>"><?= authEscape($group['title']) ?></h3><span class="staff-group-count"><?= count($group['tasks']) ?> <?= count($group['tasks'])===1?'task':'tasks' ?></span></div>
            <div class="dashboard-grid" data-reveal-group>
        <?php foreach ($group['tasks'] as $task): ?>
            <article class="dashboard-card staff-task-card">
                <div class="staff-task-top"><h3><?= authEscape($task['room_Code']) ?></h3><small>Task #<?= (int)$task['task_ID'] ?></small></div>
                <p class="staff-task-floor"><?= $task['floor_Number']!==null?'Floor '.authEscape($task['floor_Number']):'Floor not assigned' ?></p>
                <p class="staff-task-status" data-status="<?= authEscape($task['housekeeping_Status_Name']) ?>"><?= authEscape($task['housekeeping_Status_Name']) ?></p>
                <p>Room: <?= authEscape($task['room_Status_Name']) ?></p>
                <p>Assigned: <?= authEscape($task['assigned_At']??'-') ?></p>
                <?php if ($task['started_At'] || $task['completed_At']): ?><p>Start report: <?= authEscape($task['started_At']??'Not recorded') ?></p><?php endif; ?>
                <?php if ($task['completed_At']): ?><p>Completion report: <?= authEscape($task['completed_At']) ?></p><?php endif; ?>
                <?php if (trim((string)($task['remarks']??''))!==''): ?><p class="staff-task-remarks"><?= authEscape($task['remarks']) ?></p><?php endif; ?>
                <?php if ($task['inspection_reason']): ?><p>Recleaning instructions: <?= authEscape($task['inspection_reason']) ?></p><?php endif; ?>
                <?php $start=$task['task_active'] && in_array($task['housekeeping_Status_Name'],['Assigned','Needs Recleaning'],true) && $task['room_Status_Name']==='Needs Cleaning'; $complete=$task['task_active'] && $task['housekeeping_Status_Name']==='In Progress' && $task['room_Status_Name']==='Cleaning'; ?>
                <?php if ($start || $complete): ?>
                    <form action="task_progress.php" method="POST" novalidate>
                        <input type="hidden" name="auth_token" value="<?= authEscape($_SESSION['auth_token']) ?>">
                        <input type="hidden" name="task_id" value="<?= (int)$task['task_ID'] ?>">
                        <input type="hidden" name="revision" value="<?= (int)$task['inspection_revision'] ?>">
                        <input type="hidden" name="action" value="<?= $start?'start':'complete' ?>">
                        <label class="staff-task-confirm"><input type="checkbox" name="confirmed" value="1"> <?= $start?'I am starting cleaning.':'I have finished cleaning this room.' ?></label>
                        <button class="dashboard-primary" type="submit"><?= $start?'Start cleaning':'Submit for verification' ?></button>
                    </form>
                <?php elseif ($task['housekeeping_Status_Name']==='Pending Verification'): ?><p>Waiting for Admin inspection. The room is not ready yet.</p>
                <?php else: ?><p>Contact the Admin if further action is needed.</p><?php endif; ?>
            </article>
        <?php endforeach; ?>
            </div>
        </section>
        <?php endforeach; ?>
        <?php if (!$staffTasks): ?><article class="dashboard-card staff-empty"><h3>No assigned tasks</h3><p>You're all caught up. New tasks appear here when the Admin assigns them.</p></article><?php endif; ?>
    <?php endif; ?>
</section>
<section id="task-history" class="staff-history" aria-labelledby="staff-history-heading">
    <div class="staff-task-heading">
        <h2 id="staff-history-heading">My task history</h2>
        <?php if ($staffHistory!==null): ?><span class="staff-group-count"><?= $staffHistory['total'] ?> record(s)</span><?php endif; ?>
    </div>
    <p>Review past cleaning inspections, including any requests for recleaning.</p>
    <?php if ($staffHistory!==null): ?>
        <div class="dashboard-grid">
            <?php foreach ($staffHistory['rows'] as $record): ?>
                <article class="dashboard-card staff-task-card">
                    <div class="staff-task-top"><h3><?= authEscape($record['room_Code']) ?></h3><small>Task #<?= (int)$record['task_ID'] ?></small></div>
                    <p class="staff-task-floor"><?= $record['floor_Number']!==null?'Floor '.authEscape($record['floor_Number']):'Floor not assigned' ?></p>
                    <p class="staff-task-status" data-status="<?= authEscape($record['outcome']) ?>"><?= authEscape($record['outcome']) ?></p>
                    <p>Completion report: <?= authEscape($record['completed_At']??'Not recorded') ?></p>
                    <p>Inspection: <?= authEscape($record['inspected_At']??'Not recorded') ?></p>
                    <?php if ($record['report_Method']): ?><p>Reported via: <?= authEscape($record['report_Method']) ?></p><?php endif; ?>
                    <?php if ($record['reason']): ?><p class="staff-task-remarks"><?= authEscape($record['reason']) ?></p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if (!$staffHistory['rows']): ?><article class="dashboard-card staff-empty"><h3>No task history yet</h3><p>Inspection results will appear here.</p></article><?php endif; ?>
        <?php if ($staffHistory['pages']>1): ?>
            <nav class="staff-history-pagination" aria-label="Task history pages">
                <span>Page <?= $staffHistory['page'] ?> of <?= $staffHistory['pages'] ?></span>
                <?php if ($staffHistory['page']>1): ?><a class="dashboard-secondary" href="dashboard.php?history_page=<?= $staffHistory['page']-1 ?>#task-history">Previous</a><?php endif; ?>
                <?php if ($staffHistory['page']<$staffHistory['pages']): ?><a class="dashboard-secondary" href="dashboard.php?history_page=<?= $staffHistory['page']+1 ?>#task-history">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php if ($staffFeedback): ?>
    <dialog id="reservationFeedback" class="staff-feedback" aria-labelledby="staff-feedback-title"><h2 id="staff-feedback-title">Housekeeping information</h2><p><?= authEscape($staffFeedback) ?></p><form method="dialog"><button class="dashboard-primary">Okay</button></form></dialog>
<?php endif; ?>
