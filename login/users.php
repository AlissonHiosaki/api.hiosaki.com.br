<?php

require_once __DIR__ . '/auth.php';

// ======================================================
// SOMENTE FULL ACESSO — NÍVEL 99
// ======================================================

if ((int)($usuario['nivel'] ?? 0) !== 99) {

    jsonResponse([
        'success' => false,
        'error'   => 'Você não tem permissão para acessar os usuários.'
    ], 403);

}


// ======================================================
// LISTAR USUÁRIOS
// ======================================================

try {

    $stmt = db()->query("
        SELECT
            id,
            login,
            nome,
            email,
            telefone,
            avatar,
            foto,
            nivel,
            info,
            ativo,

            cep,
            endereco,
            numero,
            complemento,
            bairro,
            cidade,
            estado,

            criado_em,
            atualizado_em

        FROM usuarios

        ORDER BY id DESC
    ");

    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ==================================================
    // NORMALIZA OS DADOS
    // ==================================================

    foreach ($users as &$user) {

        $user['id'] = (int)($user['id'] ?? 0);

        $user['nivel'] = (int)($user['nivel'] ?? 2);

        $user['ativo'] = (int)($user['ativo'] ?? 0);


        // Compatibilidade avatar / foto
        if (
            empty($user['avatar']) &&
            !empty($user['foto'])
        ) {
            $user['avatar'] = $user['foto'];
        }


        if (
            empty($user['foto']) &&
            !empty($user['avatar'])
        ) {
            $user['foto'] = $user['avatar'];
        }
    }

    unset($user);


    // ==================================================
    // RESPOSTA
    // ==================================================

    jsonResponse([
        'success' => true,
        'total'   => count($users),
        'users'   => $users
    ]);


} catch (Throwable $e) {

    error_log(
        'API Login users.php: ' .
        $e->getMessage()
    );


    jsonResponse([
        'success' => false,
        'error'   => 'Não foi possível carregar os usuários.'
    ], 500);
}