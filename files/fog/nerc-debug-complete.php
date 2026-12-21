<?php

use FOG\Base\FOGCore;
use FOG\Items\TaskLog;
use FOG\Items\TaskType;
use FOG\Net\ReportToken;
use FOG\Webhook\Outbox;

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

define('FOG_MACHINE_REQUEST', true);
require __DIR__ . '/../commons/base.inc.php';

try {
    FOGCore::getHostItem(false, false, true);
    $host = FOGCore::$Host;
    $token = ReportToken::posted();
    if (!$host || !$host->isValid() || $host->get('pending') || ReportToken::refusal($host, $token) !== '') {
        http_response_code(403);
        exit;
    }
    $task = $host->get('task');
    if ((int)$task->get('typeID') !== TaskType::DEBUG) {
        http_response_code(409);
        exit;
    }

    $previousState = (int)$task->get('stateID');
    $completeState = FOGCore::getCompleteState();
    $now = FOGCore::storageNow();
    $task->set('stateID', $completeState)->set('pct', 100)->set('percent', 100)->set('stateChangedTime', $now);
    // Keep an admin cancellation or replacement task intact if it races the
    // handoff. The report token also binds this update to the exact boot.
    $completed = Outbox::transition($task, Outbox::TASK_COMPLETED, static function () use (
        $DB, $host, $task, $token, $previousState, $completeState, $now
    ) {
        $DB->query(
            'UPDATE `tasks` SET `taskStateID`=:complete, `taskPCT`=100, '
            . '`taskPercentText`=100, `taskStateChangedTime`=:now '
            . 'WHERE `taskID`=:id AND `taskHostID`=:host AND `taskTypeID`=:debug '
            . 'AND `taskStateID`=:previous AND `taskReportTokenHash`=:token',
            [],
            [
                ':complete' => $completeState,
                ':now' => $now,
                ':id' => (int)$task->get('id'),
                ':host' => (int)$host->get('id'),
                ':debug' => TaskType::DEBUG,
                ':previous' => $previousState,
                ':token' => hash('sha256', $token)
            ]
        );
        return $DB->affectedRows() === 1;
    });
    http_response_code($completed ? 204 : 409);
    if ($completed) {
        TaskLog::recordState($task);
    }
} catch (Throwable $e) {
    if (http_response_code() !== 204) {
        http_response_code(500);
    }
    error_log('NERC Debug completion failed: ' . get_class($e));
}
