<?php
require_once __DIR__.'/config.php';
try {
    if($_SERVER['REQUEST_METHOD']!=='POST') jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    $token=bearerToken();
    db()->prepare("DELETE FROM api_tokens WHERE token=?")->execute([$token]);
    jsonResponse(['success'=>true,'message'=>'Logout realizado com sucesso.']);
} catch(Throwable $e) {
    error_log('[HIOSAKI LOGOUT] '.$e->getMessage());
    jsonResponse(['success'=>false,'message'=>'Erro interno no logout.'],500);
}
