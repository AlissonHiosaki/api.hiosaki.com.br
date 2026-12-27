<?php
declare(strict_types=1);
require_once __DIR__.'/config.php';
requireMethod('GET');
requireAdminApi(usuarioPorToken());
$limit=max(1,min(200,(int)($_GET['limit'] ?? 100)));
$q=db()->prepare('SELECT id,event_type,subject_hash,source_ip,created_at FROM security_events ORDER BY id DESC LIMIT ?');
$q->bindValue(1,$limit,PDO::PARAM_INT); $q->execute();
jsonResponse(['success'=>true,'events'=>$q->fetchAll()]);
