<?php
declare(strict_types=1);

function deploymentCommand(string $webroot): ?array
{
    $scriptPath = (string) getenv('SOFTLINE_DEPLOY_SCRIPT');
    $repoPath = (string) getenv('SOFTLINE_DEPLOY_REPO');
    if (!str_starts_with($scriptPath, '/') || !str_starts_with($repoPath, '/')) {
        return null;
    }
    $script = realpath($scriptPath);
    $repo = realpath($repoPath);
    $root = realpath($webroot);
    if (!$script || !$repo || !$root || !is_file($script) || !is_readable($script) || !is_dir($repo)
        || $repo === $root || str_starts_with($repo, $root . '/')
        || str_starts_with($root, $repo . '/') || str_starts_with($script, $root . '/')
        || !function_exists('proc_open') || !is_executable('/usr/bin/timeout') || !is_executable('/bin/bash')) {
        return null;
    }

    return ['/usr/bin/timeout', '--kill-after=5s', '45s', '/bin/bash', $script, $repo, $root];
}

function runDeployment(array $command, string $log): string
{
    $home = getenv('HOME');
    $process = proc_open($command, [
        0 => ['file', '/dev/null', 'r'],
        1 => ['file', $log, 'a'],
        2 => ['redirect', 1],
    ], $pipes, null, [
        'PATH' => '/usr/local/bin:/usr/bin:/bin',
        'HOME' => $home === false ? '' : $home,
        'GIT_TERMINAL_PROMPT' => '0',
    ]);

    if (!is_resource($process)) {
        return 'Запуск не удался. Проверьте права пользователя PHP и журнал развёртывания.';
    }
    return match (proc_close($process)) {
        0 => 'Проверка GitHub завершена.',
        75 => 'Обновление уже выполняется.',
        124, 137 => 'Обновление не завершилось за отведённое время. Проверьте журнал развёртывания.',
        default => 'Не удалось обновить сайт. Проверьте журнал развёртывания.',
    };
}
