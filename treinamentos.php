<?php
// Configurar timezone corretamente (Brasil)
date_default_timezone_set('America/Sao_Paulo');

require_once 'config.php';
require_once __DIR__ . '/google_oauth_token_helper.php';

if (!$pdo->query("SHOW COLUMNS FROM clientes LIKE " . $pdo->quote('tipo_nf'))->fetch(PDO::FETCH_ASSOC)) {
    $pdo->exec("ALTER TABLE clientes ADD COLUMN `tipo_nf` VARCHAR(100) NULL DEFAULT NULL");
}

// FUNÇÃO PARA GARANTIR QUE A TABELA DE OBSERVAÇÕES EXISTA
function garantirTabelaObservacoes($pdo)
{
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'observacoes_cliente'");
        if ($stmt->rowCount() === 0) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS observacoes_cliente (
                id_observacao INT PRIMARY KEY AUTO_INCREMENT,
                id_cliente INT NOT NULL,
                titulo VARCHAR(100) NOT NULL,
                conteudo TEXT NOT NULL,
                tipo ENUM('INFORMAÇÃO', 'AJUSTE', 'PROBLEMA', 'MELHORIA', 'ATUALIZAÇÃO', 'CONTATO') DEFAULT 'INFORMAÇÃO',
                tags VARCHAR(255),
                registrado_por VARCHAR(100) DEFAULT 'Sistema',
                data_observacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_cliente (id_cliente),
                INDEX idx_tipo (tipo),
                INDEX idx_data (data_observacao),
                FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
    } catch (PDOException $e) {
        error_log("Erro ao verificar/criar tabela observacoes_cliente: " . $e->getMessage());
    }
}
garantirTabelaObservacoes($pdo);



function calcularScoreGeralCliente(PDO $pdo, $idCliente) {
    static $cache = [];
    if (isset($cache[$idCliente])) return $cache[$idCliente];

    $processos = [
        'produtos' => 20,
        'clientes' => 10,
        'orcamento' => 3,
        'pdv' => 5,
        'boleto' => 2,
        'nota_fiscal' => 2,
        'customizacoes' => 5
    ];

    $stmt = $pdo->prepare("SELECT processo, utiliza_modulo, nivel, meta_minima, uso_real, operacoes_suporte, erros_retrabalho 
                           FROM treinamento_efetivo_cliente 
                           WHERE id_cliente = ?");
    $stmt->execute([$idCliente]);
    $avaliacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $dbData = [];
    foreach ($avaliacoes as $row) {
        $dbData[$row['processo']] = $row;
    }

    $totalScore = 0;
    $countAplicavel = 0;

    foreach ($processos as $slug => $defaultMeta) {
        $utiliza = isset($dbData[$slug]) ? (int)($dbData[$slug]['utiliza_modulo']) : 1;
        if ($utiliza === 0) continue;

        $nivel = isset($dbData[$slug]) ? (int)$dbData[$slug]['nivel'] : 0;
        $meta = isset($dbData[$slug]) ? (int)$dbData[$slug]['meta_minima'] : $defaultMeta;
        $uso = isset($dbData[$slug]) ? (int)$dbData[$slug]['uso_real'] : 0;
        $suporte = isset($dbData[$slug]) ? (int)$dbData[$slug]['operacoes_suporte'] : 0;
        $erros = isset($dbData[$slug]) ? (int)$dbData[$slug]['erros_retrabalho'] : 0;
        
        $suporte = max(0, min($uso, $suporte));
        $erros = max(0, min($uso, $erros));

        $nivelScore = ($nivel / 4) * 100;
        $usoScore = $meta > 0 ? max(0, min(100, ($uso / $meta) * 100)) : 100;
        $autonomia = $uso > 0 ? max(0, min(100, (($uso - $suporte) / $uso) * 100)) : 0;
        $qualidade = $uso > 0 ? max(0, min(100, (($uso - $erros) / $uso) * 100)) : 0;

        $score = ($nivelScore * 0.4) + ($usoScore * 0.2) + ($autonomia * 0.2) + ($qualidade * 0.2);
        
        $totalScore += $score;
        $countAplicavel++;
    }

    $resultado = 'N/A';
    if ($countAplicavel > 0) {
        $resultado = round($totalScore / $countAplicavel) . '%';
    }
    
    $cache[$idCliente] = $resultado;
    return $resultado;
}

function treinamentosTemColuna(PDO $pdo, $coluna, $forceRefresh = false)
{
    static $cache = [];
    if (!$forceRefresh && isset($cache[$coluna])) {
        return $cache[$coluna];
    }

    try {
        $stmt = $pdo->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'treinamentos' AND COLUMN_NAME = ? LIMIT 1");
        $stmt->execute([$coluna]);
        $cache[$coluna] = (bool) $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $cache[$coluna] = false;
    }

    return $cache[$coluna];
}

function garantirColunasIntegracaoAgendaApi(PDO $pdo): bool
{
    $colunas = [
        'gestaopro_agenda_id' => 'BIGINT NULL',
        'gestaopro_agenda_usuario' => 'INT NULL'
    ];

    foreach ($colunas as $coluna => $definicao) {
        if (treinamentosTemColuna($pdo, $coluna)) {
            continue;
        }
        $erroAlteracao = null;
        try {
            $pdo->exec("ALTER TABLE treinamentos ADD COLUMN `{$coluna}` {$definicao}");
        } catch (Throwable $e) {
            // Revalida abaixo para cobrir execuÃ§Ãµes simultÃ¢neas da pÃ¡gina.
            $erroAlteracao = $e->getMessage();
        }
        if (!treinamentosTemColuna($pdo, $coluna, true)) {
            error_log("NÃ£o foi possÃ­vel criar a coluna {$coluna} em treinamentos: " . ($erroAlteracao ?: 'erro desconhecido'));
            return false;
        }
    }

    try {
        $indices = $pdo->query("SHOW INDEX FROM treinamentos")->fetchAll(PDO::FETCH_ASSOC);
        $temIndiceUnico = false;
        foreach ($indices as $indice) {
            if (($indice['Key_name'] ?? '') === 'uq_treinamentos_gestaopro_agenda') {
                $temIndiceUnico = true;
                break;
            }
        }
        if (!$temIndiceUnico) {
            $pdo->exec("ALTER TABLE treinamentos ADD UNIQUE KEY uq_treinamentos_gestaopro_agenda (gestaopro_agenda_usuario, gestaopro_agenda_id)");
        }
        return true;
    } catch (Throwable $e) {
        error_log('NÃ£o foi possÃ­vel criar o Ã­ndice Ãºnico da agenda GestãoPRO: ' . $e->getMessage());
        return false;
    }
}

function obterColunaEmailContato(PDO $pdo)
{
    $candidatas = ['email', 'email_contato', 'e_mail'];
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM contatos");
        $colunas = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return null;
    }

    $mapa = [];
    foreach ($colunas as $colunaReal) {
        $mapa[strtolower((string) $colunaReal)] = (string) $colunaReal;
    }
    foreach ($candidatas as $coluna) {
        $chave = strtolower($coluna);
        if (isset($mapa[$chave])) {
            return $mapa[$chave];
        }
    }

    return null;
}

function extrairEmailsValidos($valor)
{
    $valor = trim((string) $valor);
    if ($valor === '') {
        return [];
    }

    $partes = preg_split('/[,\s;]+/', $valor);
    $emails = [];
    foreach ($partes as $parte) {
        $email = trim($parte);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $emails[] = $email;
        }
    }

    return $emails;
}

function normalizarDataTreinamento($valor)
{
    $valor = trim((string) $valor);
    if ($valor === '') {
        return null;
    }

    $timezone = new DateTimeZone('America/Sao_Paulo');
    $formatos = ['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i'];

    foreach ($formatos as $formato) {
        $dt = DateTime::createFromFormat($formato, $valor, $timezone);
        if ($dt instanceof DateTime) {
            return $dt->format('Y-m-d H:i:s');
        }
    }

    try {
        $dt = new DateTime($valor, $timezone);
        return $dt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return null;
    }
}

function existeConflitoHorarioTreinamento(PDO $pdo, $dataTreinamento, $idTreinamentoAtual = null)
{
    $dataTreinamento = trim((string) $dataTreinamento);
    if ($dataTreinamento === '') {
        return false;
    }

    try {
        $inicio = new DateTime($dataTreinamento, new DateTimeZone('America/Sao_Paulo'));
    } catch (Throwable $e) {
        return false;
    }

    $inicio->setTime((int) $inicio->format('H'), (int) $inicio->format('i'), 0);
    $fim = clone $inicio;
    $fim->modify('+1 minute');

    $sql = "SELECT id_treinamento
            FROM treinamentos
            WHERE data_treinamento >= ?
              AND data_treinamento < ?";
    $params = [$inicio->format('Y-m-d H:i:s'), $fim->format('Y-m-d H:i:s')];

    $idTreinamentoAtual = (int) $idTreinamentoAtual;
    if ($idTreinamentoAtual > 0) {
        $sql .= " AND id_treinamento <> ?";
        $params[] = $idTreinamentoAtual;
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (bool) $stmt->fetch(PDO::FETCH_ASSOC);
}

function obterConvidadosCliente(PDO $pdo, $idCliente)
{
    $colunaEmailContato = obterColunaEmailContato($pdo);
    if (!$colunaEmailContato) {
        return [];
    }

    $stmt = $pdo->prepare("SELECT nome, `{$colunaEmailContato}` as contato_email FROM contatos WHERE id_cliente = ? ORDER BY nome ASC");
    $stmt->execute([$idCliente]);
    $contatos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $convidados = [];
    $emailsUnicos = [];

    foreach ($contatos as $contato) {
        $nome = trim((string) ($contato['nome'] ?? ''));
        $emails = extrairEmailsValidos($contato['contato_email'] ?? '');

        foreach ($emails as $email) {
            $emailKey = strtolower($email);
            if (isset($emailsUnicos[$emailKey])) {
                continue;
            }
            $emailsUnicos[$emailKey] = true;

            $convidado = ['email' => $email];
            if ($nome !== '') {
                $convidado['displayName'] = $nome;
            }
            $convidados[] = $convidado;
        }
    }

    return $convidados;
}

function formatarNomeClienteExibicao(string $nomeCliente, ?string $statusCliente, ?string $dataFimCliente): string
{
    $nomeCliente = trim($nomeCliente);
    $statusCliente = trim((string) $statusCliente);
    $dataFimCliente = trim((string) $dataFimCliente);

    $statusUpper = strtoupper($statusCliente);
    $statusEncerrado = in_array($statusUpper, ['ENCERRADO', 'CONCLUIDA'], true);
    $dataFimPreenchido = $dataFimCliente !== ''
        && $dataFimCliente !== '0000-00-00'
        && $dataFimCliente !== '0000-00-00 00:00:00';

    $clienteEncerrado = $statusEncerrado && $dataFimPreenchido;

    return $clienteEncerrado ? $nomeCliente . ' - Encerrado' : $nomeCliente;
}

function garantirColunaGoogleAgenda(PDO $pdo)
{
    if (treinamentosTemColuna($pdo, 'google_agenda_link')) {
        return true;
    }

    $comandos = [
        "ALTER TABLE treinamentos ADD COLUMN google_agenda_link VARCHAR(500) NULL AFTER google_event_link",
        "ALTER TABLE treinamentos ADD COLUMN google_agenda_link VARCHAR(500) NULL",
        "ALTER TABLE treinamentos ADD COLUMN IF NOT EXISTS google_agenda_link VARCHAR(500) NULL"
    ];

    foreach ($comandos as $sql) {
        try {
            $pdo->exec($sql);
            break;
        } catch (Throwable $e) {
            // tenta próximo comando
        }
    }

    return treinamentosTemColuna($pdo, 'google_agenda_link', true);
}

function salvarGoogleAgendaLink(PDO $pdo, $idTreinamento, $linkAgenda)
{
    $valor = $linkAgenda !== '' ? $linkAgenda : null;

    try {
        $stmt = $pdo->prepare("UPDATE treinamentos SET google_agenda_link = ? WHERE id_treinamento = ?");
        $stmt->execute([$valor, $idTreinamento]);
        return [true, null];
    } catch (Throwable $e) {
        if (!garantirColunaGoogleAgenda($pdo)) {
            return [false, "não foi possível criar/usar a coluna google_agenda_link."];
        }

        try {
            $stmt = $pdo->prepare("UPDATE treinamentos SET google_agenda_link = ? WHERE id_treinamento = ?");
            $stmt->execute([$valor, $idTreinamento]);
            return [true, null];
        } catch (Throwable $e2) {
            return [false, $e2->getMessage()];
        }
    }
}

function garantirColunaMarcacaoPendencia(PDO $pdo)
{
    if (treinamentosTemColuna($pdo, 'tipo_pendencia_encerramento')) {
        return true;
    }

    $comandos = [
        "ALTER TABLE treinamentos ADD COLUMN tipo_pendencia_encerramento VARCHAR(20) NULL AFTER observacoes",
        "ALTER TABLE treinamentos ADD COLUMN tipo_pendencia_encerramento VARCHAR(20) NULL",
        "ALTER TABLE treinamentos ADD COLUMN IF NOT EXISTS tipo_pendencia_encerramento VARCHAR(20) NULL"
    ];

    foreach ($comandos as $sql) {
        try {
            $pdo->exec($sql);
            break;
        } catch (Throwable $e) {
            // tenta proximo comando
        }
    }

    return treinamentosTemColuna($pdo, 'tipo_pendencia_encerramento', true);
}

function garantirColunaTreinamentoRealizado(PDO $pdo)
{
    if (treinamentosTemColuna($pdo, 'treinamento_realizado')) {
        return true;
    }

    $comandos = [
        "ALTER TABLE treinamentos ADD COLUMN treinamento_realizado TINYINT(1) DEFAULT 1 AFTER status",
        "ALTER TABLE treinamentos ADD COLUMN treinamento_realizado TINYINT(1) DEFAULT 1",
        "ALTER TABLE treinamentos ADD COLUMN IF NOT EXISTS treinamento_realizado TINYINT(1) DEFAULT 1"
    ];

    foreach ($comandos as $sql) {
        try {
            $pdo->exec($sql);
            break;
        } catch (Throwable $e) {
            // tenta proximo comando
        }
    }

    return treinamentosTemColuna($pdo, 'treinamento_realizado', true);
}

function garantirTabelaPendenciasTreinamentos(PDO $pdo)
{
    $sql = "CREATE TABLE IF NOT EXISTS pendencias_treinamentos (
        id_pendencia INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_treinamento INT NOT NULL,
        id_cliente INT NULL,
        status_pendencia VARCHAR(20) NOT NULL DEFAULT 'ABERTA',
        observacao_finalizacao TEXT NULL,
        referencia_chamado VARCHAR(255) NULL,
        observacao_conclusao TEXT NULL,
        data_criacao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        data_atualizacao DATETIME NULL,
        data_conclusao DATETIME NULL,
        UNIQUE KEY uq_pendencia_treinamento (id_treinamento),
        KEY idx_status_pendencia (status_pendencia),
        KEY idx_cliente_pendencia (id_cliente)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    try {
        $pdo->exec($sql);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function garantirTabelaMateriaisTreinamentos(PDO $pdo)
{
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS materiais_treinamentos (
            id_material INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            id_treinamento INT NOT NULL,
            id_cliente INT NULL,
            cliente_nome VARCHAR(255) NOT NULL,
            tema_solicitado TEXT NOT NULL,
            data_solicitacao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            status_material VARCHAR(20) NOT NULL DEFAULT 'ABERTO',
            data_envio DATETIME NULL,
            UNIQUE KEY uq_material_treinamento (id_treinamento),
            KEY idx_status_material (status_material),
            KEY idx_cliente_material (id_cliente)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return true;
    } catch (Throwable $e) {
        error_log('Erro ao preparar materiais_treinamentos: ' . $e->getMessage());
        return false;
    }
}

function criarServicoGoogleCalendarStatus()
{
    $autoloadPath = __DIR__ . '/vendor/autoload.php';
    $credentialsPath = appGoogleCredentialsPath();
    $tokenPath = appGoogleTokenPath();

    if (!file_exists($autoloadPath) || !file_exists($credentialsPath) || !file_exists($tokenPath)) {
        return [null, 'integracao_google_nao_configurada'];
    }

    require_once $autoloadPath;

    $tokenData = json_decode(file_get_contents($tokenPath), true);
    if (!is_array($tokenData)) {
        return [null, 'token_google_invalido'];
    }

    try {
        $client = new Google\Client();
        $client->setAuthConfig($credentialsPath);
        $client->addScope(\Google\Service\Calendar::CALENDAR);
        $client->setAccessType('offline');
        $client->setAccessToken($tokenData);

        if ($client->isAccessTokenExpired()) {
            $refreshToken = $client->getRefreshToken();
            if (empty($refreshToken)) {
                return [null, 'token_expirado_sem_refresh'];
            }

            $novoToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (isset($novoToken['error'])) {
                if ((string) $novoToken['error'] === 'invalid_grant') {
                    return [null, 'token_revogado'];
                }
                return [null, 'falha_renovar_token'];
            }
            $tokenAtualizado = $client->getAccessToken();
            if (empty($tokenAtualizado['refresh_token']) && !empty($refreshToken)) {
                $tokenAtualizado['refresh_token'] = $refreshToken;
            }
            file_put_contents($tokenPath, json_encode($tokenAtualizado));
        }

        return [new Google\Service\Calendar($client), null];
    } catch (Throwable $e) {
        return [null, 'erro_inicializar_google'];
    }
}

function obterStatusConvitesGoogle(array $listaTreinamentos)
{
    $statusPorTreinamento = [];
    $itensComEvento = [];

    foreach ($listaTreinamentos as $t) {
        $idTreinamento = (int) ($t['id_treinamento'] ?? 0);
        if ($idTreinamento <= 0) {
            continue;
        }

        $googleEventId = trim((string) ($t['google_event_id'] ?? ''));
        if ($googleEventId === '') {
            $statusPorTreinamento[$idTreinamento] = [
                'tipo' => 'sem_evento',
                'label' => 'Sem evento',
                'badge' => 'bg-secondary'
            ];
            continue;
        }

        $statusPorTreinamento[$idTreinamento] = [
            'tipo' => 'pendente_verificacao',
            'label' => 'Verificando',
            'badge' => 'bg-light text-dark border'
        ];
        $itensComEvento[$idTreinamento] = $googleEventId;
    }

    if (empty($itensComEvento)) {
        return $statusPorTreinamento;
    }

    [$service, $erroServico] = criarServicoGoogleCalendarStatus();
    if (!$service) {
        $labelErro = 'Sem validacao';
        if ($erroServico === 'token_revogado' || $erroServico === 'token_expirado_sem_refresh') {
            $labelErro = 'Reautenticar Google';
        }

        foreach ($itensComEvento as $idTreinamento => $googleEventId) {
            $statusPorTreinamento[$idTreinamento] = [
                'tipo' => 'erro',
                'label' => $labelErro,
                'badge' => 'bg-warning text-dark'
            ];
        }
        return $statusPorTreinamento;
    }

    foreach ($itensComEvento as $idTreinamento => $googleEventId) {
        try {
            $evento = $service->events->get('primary', $googleEventId);
            $attendees = $evento->getAttendees();
            $qtdConvidados = is_array($attendees) ? count($attendees) : 0;

            if ($qtdConvidados > 0) {
                $statusPorTreinamento[$idTreinamento] = [
                    'tipo' => 'enviado',
                    'label' => 'Enviado (' . $qtdConvidados . ')',
                    'badge' => 'bg-success'
                ];
            } else {
                $statusPorTreinamento[$idTreinamento] = [
                    'tipo' => 'nao_enviado',
                    'label' => 'Nao enviado',
                    'badge' => 'bg-danger'
                ];
            }
        } catch (Throwable $e) {
            $codigo = (int) $e->getCode();
            if ($codigo === 404) {
                $statusPorTreinamento[$idTreinamento] = [
                    'tipo' => 'evento_inexistente',
                    'label' => 'Evento nao existe',
                    'badge' => 'bg-danger'
                ];
            } else {
                $statusPorTreinamento[$idTreinamento] = [
                    'tipo' => 'erro',
                    'label' => 'Erro validacao',
                    'badge' => 'bg-warning text-dark'
                ];
            }
        }
    }

    return $statusPorTreinamento;
}

function sincronizarGoogleMeetAutomatico($pdo, $idTreinamento)
{
    try {
        $autoloadPath = __DIR__ . '/vendor/autoload.php';
        $credentialsPath = appGoogleCredentialsPath();
        $tokenPath = googleTokenPath();
        $authStartUrl = 'google_calendar_sync.php?id_treinamento=' . (int) $idTreinamento . '&start_auth=1';

        if (!file_exists($autoloadPath) || !file_exists($credentialsPath)) {
            return ['success' => false, 'message' => 'Integração Google não configurada.'];
        }

        require_once $autoloadPath;

        if (!file_exists($tokenPath)) {
            return ['success' => false, 'message' => 'Autenticação Google necessária.', 'needs_auth' => true, 'auth_start_url' => $authStartUrl];
        }

        $tokenData = googleLoadTokenData($tokenPath);
        if (!is_array($tokenData)) {
            return ['success' => false, 'message' => 'Token Google inválido.', 'needs_auth' => true, 'auth_start_url' => $authStartUrl];
        }

        $client = new Google\Client();
        $client->setAuthConfig($credentialsPath);
        $client->addScope(Google\Service\Calendar::CALENDAR);
        $client->setAccessType('offline');
        $client->setAccessToken($tokenData);

        if ($client->isAccessTokenExpired()) {
            $refreshToken = $client->getRefreshToken();
            if (empty($refreshToken)) {
                return ['success' => false, 'message' => 'Sessão Google expirada. Faça login novamente.', 'needs_auth' => true, 'auth_start_url' => $authStartUrl];
            }

            try {
                $novoToken = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            } catch (Throwable $e) {
                if (googleIsInvalidGrantError($e)) {
                    googleForgetToken($tokenPath);
                    return ['success' => false, 'message' => 'Sessao Google expirada. Faca login novamente.', 'needs_auth' => true, 'auth_start_url' => $authStartUrl];
                }
                throw $e;
            }
            if (isset($novoToken['error'])) {
                if (googleIsInvalidGrantError($novoToken)) {
                    googleForgetToken($tokenPath);
                    return ['success' => false, 'message' => 'Sessao Google expirada. Faca login novamente.', 'needs_auth' => true, 'auth_start_url' => $authStartUrl];
                }
                return ['success' => false, 'message' => 'Falha ao renovar token Google.', 'needs_auth' => true, 'auth_start_url' => $authStartUrl];
            }

            googlePersistToken($client, $novoToken, $tokenPath);
        }

        $stmt = $pdo->prepare("SELECT t.*, c.fantasia as cliente_nome, co.nome as contato_nome
                               FROM treinamentos t
                               LEFT JOIN clientes c ON t.id_cliente = c.id_cliente
                               LEFT JOIN contatos co ON t.id_contato = co.id_contato
                               WHERE t.id_treinamento = ?");
        $stmt->execute([$idTreinamento]);
        $treinamento = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$treinamento || empty($treinamento['data_treinamento'])) {
            return ['success' => false, 'message' => 'Treinamento inválido para sincronização.'];
        }

        $service = new Google\Service\Calendar($client);
        $startDate = new DateTime($treinamento['data_treinamento'], new DateTimeZone('America/Sao_Paulo'));
        $endDate = clone $startDate;
        $endDate->modify('+60 minutes');

        $convidados = obterConvidadosCliente($pdo, (int) $treinamento['id_cliente']);
        $descricaoConvidados = 'Sem e-mail cadastrado';
        if (!empty($convidados)) {
            $itensDescricao = [];
            foreach ($convidados as $convidado) {
                $displayName = trim((string) ($convidado['displayName'] ?? ''));
                $email = trim((string) ($convidado['email'] ?? ''));
                if ($email === '') {
                    continue;
                }
                $itensDescricao[] = $displayName !== '' ? ($displayName . ' (' . $email . ')') : $email;
            }
            if (!empty($itensDescricao)) {
                $descricaoConvidados = implode(', ', $itensDescricao);
            }
        }

        $eventData = [
            'summary' => '#' . $treinamento['id_treinamento'] . ' Treinamento: ' . ($treinamento['cliente_nome'] ?? 'Cliente'),
            'description' => "Tema: " . ($treinamento['tema'] ?? '') . "\nConvidados: " . $descricaoConvidados,
            'start' => ['dateTime' => $startDate->format('Y-m-d\TH:i:s'), 'timeZone' => 'America/Sao_Paulo'],
            'end' => ['dateTime' => $endDate->format('Y-m-d\TH:i:s'), 'timeZone' => 'America/Sao_Paulo'],
            'conferenceData' => [
                'createRequest' => [
                    'requestId' => 'treino-' . $treinamento['id_treinamento'] . '-' . time(),
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet']
                ]
            ]
        ];

        if (!empty($convidados)) {
            $eventData['attendees'] = $convidados;
        }

        $event = new Google\Service\Calendar\Event($eventData);
        $googleEventIdExistente = trim((string) ($treinamento['google_event_id'] ?? ''));

        if ($googleEventIdExistente !== '') {
            $eventDataUpdate = $eventData;
            unset($eventDataUpdate['conferenceData']);
            $eventUpdate = new Google\Service\Calendar\Event($eventDataUpdate);

            try {
                $createdEvent = $service->events->patch('primary', $googleEventIdExistente, $eventUpdate, ['sendUpdates' => 'all']);
            } catch (Throwable $e) {
                $createdEvent = $service->events->insert('primary', $event, ['conferenceDataVersion' => 1, 'sendUpdates' => 'all']);
            }
        } else {
            $createdEvent = $service->events->insert('primary', $event, ['conferenceDataVersion' => 1, 'sendUpdates' => 'all']);
        }

        $googleEventId = $createdEvent->getId();
        $googleMeetLink = $createdEvent->getHangoutLink();
        $googleAgendaLink = trim((string) $createdEvent->htmlLink);

        if (empty($googleMeetLink)) {
            $conferenceData = $createdEvent->getConferenceData();
            if ($conferenceData && $conferenceData->getEntryPoints()) {
                foreach ($conferenceData->getEntryPoints() as $entryPoint) {
                    if ($entryPoint->getEntryPointType() === 'video' && !empty($entryPoint->getUri())) {
                        $googleMeetLink = $entryPoint->getUri();
                        break;
                    }
                }
            }
        }

        if (empty($googleMeetLink)) {
            $googleMeetLink = $googleAgendaLink;
        }

        if (treinamentosTemColuna($pdo, 'google_agenda_link')) {
            $stmtUpdate = $pdo->prepare("UPDATE treinamentos SET google_event_id = ?, google_event_link = ?, google_agenda_link = ? WHERE id_treinamento = ?");
            $stmtUpdate->execute([$googleEventId, $googleMeetLink, $googleAgendaLink, $idTreinamento]);
        } else {
            $stmtUpdate = $pdo->prepare("UPDATE treinamentos SET google_event_id = ?, google_event_link = ? WHERE id_treinamento = ?");
            $stmtUpdate->execute([$googleEventId, $googleMeetLink, $idTreinamento]);
        }

        return [
            'success' => true,
            'message' => 'Google Meet criado com sucesso.',
            'google_event_link' => $googleMeetLink,
            'google_agenda_link' => $googleAgendaLink
        ];
    } catch (Throwable $e) {
        if (googleIsInvalidGrantError($e)) {
            googleForgetToken($tokenPath ?? googleTokenPath());
            return ['success' => false, 'message' => 'Sessao Google expirada. Faca login novamente.', 'needs_auth' => true, 'auth_start_url' => 'google_calendar_sync.php?id_treinamento=' . (int) $idTreinamento . '&start_auth=1'];
        }
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

// --- LÓGICA DE ALERTA: CLIENTES SEM AGENDAMENTO (PRÓXIMOS 3 DIAS) ---
$sql_alerta = "SELECT fantasia FROM clientes 
               WHERE (data_fim IS NULL OR data_fim = '0000-00-00') 
               AND id_cliente NOT IN (
                   SELECT DISTINCT id_cliente FROM treinamentos 
                   WHERE data_treinamento >= CURDATE() 
                   AND data_treinamento <= DATE_ADD(CURDATE(), INTERVAL 5 DAY)
               )";
$clientes_sem_agenda = $pdo->query($sql_alerta)->fetchAll(PDO::FETCH_COLUMN);

// --- CONTAGENS PARA OS CARDS ---
$total_clientes = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE (data_fim IS NULL OR data_fim = '0000-00-00')")->fetchColumn();
$total_treinamentos = (int) $pdo->query("SELECT COUNT(*) FROM treinamentos")->fetchColumn();
$treinamentos_pendentes = (int) $pdo->query("SELECT COUNT(*) FROM treinamentos WHERE UPPER(status) = 'PENDENTE'")->fetchColumn();
$treinamentos_resolvidos = (int) $pdo->query("SELECT COUNT(*) FROM treinamentos WHERE UPPER(status) = 'RESOLVIDO'")->fetchColumn();
$total_pendencias_treinamentos = 0;
try {
    $total_pendencias_treinamentos = (int) $pdo->query("SELECT COUNT(*) FROM pendencias_treinamentos WHERE status_pendencia = 'ABERTA'")->fetchColumn();
} catch (Throwable $e) {
    $total_pendencias_treinamentos = 0;
}
$total_hoje = (int) $pdo->query("SELECT COUNT(*) FROM treinamentos WHERE DATE(data_treinamento) = CURDATE() AND UPPER(status) = 'PENDENTE'")->fetchColumn();

$integracaoAgendaApiDisponivel = garantirColunasIntegracaoAgendaApi($pdo);
$agendamentosApiImportados = [];
$clientesApiVinculados = [];
$clientesApiIdsDuplicados = [];
$contagemVinculosApiCliente = [];
$clientesApiNomesLocais = [];
$contatosClientesApi = [];
$temasTreinamentoApi = [
    'INSTALAÇÃO SISTEMA',
    'CONFIGURAR GESTAOGPT',
    'CONFIGURAR ASSISTÊNCIAPRO',
    'CADASTROS/ESTOQUE',
    'CUSTOMIZAÇÕES',
    'VENDAS',
    'COMPRAS',
    'FATURAMENTO/NF',
    'FINANCEIRO/BOLETOS/CAIXA',
    'PRODUÇÃO/OS',
    'RELATÓRIOS',
    'ATENDIMENTOS',
    'DUVIDAS',
];
if ($integracaoAgendaApiDisponivel) {
    try {
        $stmtApiImportados = $pdo->query("SELECT gestaopro_agenda_id, id_treinamento, google_event_id FROM treinamentos WHERE gestaopro_agenda_usuario = 53 AND gestaopro_agenda_id IS NOT NULL");
        foreach ($stmtApiImportados->fetchAll(PDO::FETCH_ASSOC) as $registroApiImportado) {
            $agendamentosApiImportados[(string) $registroApiImportado['gestaopro_agenda_id']] = [
                'id_treinamento' => (int) $registroApiImportado['id_treinamento'],
                'google_event_id' => trim((string) ($registroApiImportado['google_event_id'] ?? ''))
            ];
        }
    } catch (Throwable $e) {
        error_log('Falha ao consultar treinamentos importados da agenda GestãoPRO: ' . $e->getMessage());
        $integracaoAgendaApiDisponivel = false;
    }
}
try {
    $stmtClientesApi = $pdo->query("SELECT ID_CLIENTE_API, fantasia FROM clientes WHERE fantasia IS NOT NULL AND TRIM(fantasia) <> ''");
    foreach ($stmtClientesApi->fetchAll(PDO::FETCH_ASSOC) as $clienteApi) {
        $idClienteApi = trim((string) ($clienteApi['ID_CLIENTE_API'] ?? ''));
        if ($idClienteApi !== '') {
            $contagemVinculosApiCliente[$idClienteApi] = ($contagemVinculosApiCliente[$idClienteApi] ?? 0) + 1;
        }
        $clientesApiNomesLocais[] = (string) $clienteApi['fantasia'];
    }
    foreach ($contagemVinculosApiCliente as $idClienteApi => $quantidadeVinculos) {
        if ($quantidadeVinculos === 1) {
            $clientesApiVinculados[$idClienteApi] = true;
        } else {
            $clientesApiIdsDuplicados[$idClienteApi] = true;
        }
    }
} catch (Throwable $e) {
    error_log('Falha ao consultar vÃ­nculos dos clientes com a API GestãoPRO: ' . $e->getMessage());
}

// --- PÁGINA DE TREINAMENTOS ---
// Removida lógica de inatividade local (agora no Dashboard)

// Filtros de busca por cliente removidos da UI - mantendo apenas ordenação e paginação
$filtro_cliente = ''; // Desativado para simplificação via treinamentos.php
try {
    $stmtContatosAgenda = $pdo->query("SELECT cl.id_cliente, cl.ID_CLIENTE_API, cl.fantasia, ct.id_contato, ct.nome
        FROM clientes cl JOIN contatos ct ON ct.id_cliente = cl.id_cliente
        WHERE ct.nome IS NOT NULL AND TRIM(ct.nome) <> '' ORDER BY ct.nome ASC");
    foreach ($stmtContatosAgenda->fetchAll(PDO::FETCH_ASSOC) as $contatoAgenda) {
        $contatosClientesApi[] = [
            'id_cliente' => (int)$contatoAgenda['id_cliente'],
            'id_api' => trim((string)($contatoAgenda['ID_CLIENTE_API'] ?? '')),
            'cliente' => (string)($contatoAgenda['fantasia'] ?? ''),
            'id_contato' => (int)$contatoAgenda['id_contato'],
            'nome' => (string)$contatoAgenda['nome'],
        ];
    }
} catch (Throwable $e) {
    error_log('Falha ao carregar contatos para importação de treinamentos da API: ' . $e->getMessage());
}

$mostrar_todos = isset($_GET['mostrar_todos']) ? true : false;
$clientesParaVinculoAgenda = $pdo->query("SELECT id_cliente, fantasia FROM clientes WHERE fantasia IS NOT NULL AND TRIM(fantasia) <> '' ORDER BY fantasia")->fetchAll(PDO::FETCH_ASSOC);
$where_conditions = []; // Alterado: agora mostramos treinamentos independentemente do cliente estar ativo ou encerrado
$params = [];

// Por padrão, mostramos apenas pendentes
if (!$mostrar_todos) {
    $where_conditions[] = "UPPER(t.status) = 'PENDENTE'";
}


$where_sql = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Exportação XLS de treinamentos resolvidos por período
if (isset($_GET['exportar_xls'])) {
    if (empty($data_inicio_export) || empty($data_fim_export)) {
        $erro_exportacao = "Informe data início e data fim para exportar.";
    } else {
        $data_inicio_obj = DateTime::createFromFormat('Y-m-d', $data_inicio_export);
        $data_fim_obj = DateTime::createFromFormat('Y-m-d', $data_fim_export);

        $data_inicio_valida = $data_inicio_obj && $data_inicio_obj->format('Y-m-d') === $data_inicio_export;
        $data_fim_valida = $data_fim_obj && $data_fim_obj->format('Y-m-d') === $data_fim_export;

        if (!$data_inicio_valida || !$data_fim_valida) {
            $erro_exportacao = "Datas inválidas para exportação.";
        } else {
            $data_inicio_sql = $data_inicio_obj->format('Y-m-d') . ' 00:00:00';
            $data_fim_sql = $data_fim_obj->format('Y-m-d') . ' 23:59:59';

            if ($data_inicio_sql > $data_fim_sql) {
                $erro_exportacao = "A data início não pode ser maior que a data fim.";
            } else {
                $sql_export = "
                    SELECT
                        t.data_treinamento,
                        c.fantasia,
                        c.vendedor,
                        co.nome AS nome_contato,
                        t.tema,
                        t.observacoes
                    FROM treinamentos t
                    LEFT JOIN clientes c ON t.id_cliente = c.id_cliente
                    LEFT JOIN contatos co ON t.id_contato = co.id_contato
                    WHERE UPPER(t.status) = 'RESOLVIDO'
                      AND (c.data_fim IS NULL OR c.data_fim = '0000-00-00')
                      AND t.data_treinamento BETWEEN ? AND ?
                ";

                $params_export = [$data_inicio_sql, $data_fim_sql];

                if (!empty($filtro_cliente)) {
                    $sql_export .= " AND c.fantasia LIKE ?";
                    $params_export[] = "%{$filtro_cliente}%";
                }

                $sql_export .= " ORDER BY t.data_treinamento ASC";

                $stmt_export = $pdo->prepare($sql_export);
                $stmt_export->execute($params_export);
                $dados_export = $stmt_export->fetchAll(PDO::FETCH_ASSOC);

                $nome_arquivo = 'relatorio_treinamentos_' . date('Ymd_His') . '.xls';
                header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
                header('Content-Disposition: attachment; filename="' . $nome_arquivo . '"');
                header('Pragma: no-cache');
                header('Expires: 0');

                echo "\xEF\xBB\xBF";
                echo "<table border='1'>";
                echo "<tr>";
                echo "<th>data_treinamento</th>";
                echo "<th>fantasia</th>";
                echo "<th>vendedor</th>";
                echo "<th>nome_contato</th>";
                echo "<th>tema</th>";
                echo "<th>observacoes</th>";
                echo "</tr>";

                foreach ($dados_export as $linha) {
                    echo "<tr>";
                    echo "<td>" . htmlspecialchars(!empty($linha['data_treinamento']) ? date('d/m/Y H:i', strtotime($linha['data_treinamento'])) : '', ENT_QUOTES, 'UTF-8') . "</td>";
                    echo "<td>" . htmlspecialchars($linha['fantasia'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                    echo "<td>" . htmlspecialchars($linha['vendedor'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                    echo "<td>" . htmlspecialchars($linha['nome_contato'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                    echo "<td>" . htmlspecialchars($linha['tema'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                    echo "<td>" . htmlspecialchars($linha['observacoes'] ?? '', ENT_QUOTES, 'UTF-8') . "</td>";
                    echo "</tr>";
                }

                echo "</table>";
                exit;
            }
        }
    }
}

// Lógica para Enviar Treinamento para Pendências (pendencias_treinamentos)
if (isset($_GET['enviar_pendencia'])) {
    $id = (int) $_GET['enviar_pendencia'];
    if ($id > 0) {
        try {
            $pdo->beginTransaction();

            // Obter id_cliente e observações do treinamento
            $stmtInfo = $pdo->prepare("SELECT id_cliente, observacoes FROM treinamentos WHERE id_treinamento = ?");
            $stmtInfo->execute([$id]);
            $infoTreino = $stmtInfo->fetch(PDO::FETCH_ASSOC);
            $idClienteReabrir = (int) ($infoTreino['id_cliente'] ?? 0);
            $obsReabrir = trim((string) ($infoTreino['observacoes'] ?? ''));

            // Criar/reabrir pendência na tabela pendencias_treinamentos
            garantirTabelaPendenciasTreinamentos($pdo);
            $stmtPend = $pdo->prepare(
                "INSERT INTO pendencias_treinamentos
                    (id_treinamento, id_cliente, status_pendencia, observacao_finalizacao, data_criacao, data_atualizacao)
                 VALUES (?, ?, 'ABERTA', ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    id_cliente = VALUES(id_cliente),
                    status_pendencia = 'ABERTA',
                    observacao_finalizacao = VALUES(observacao_finalizacao),
                    observacao_conclusao = NULL,
                    data_atualizacao = NOW(),
                    data_conclusao = NULL"
            );
            $stmtPend->execute([
                $id,
                $idClienteReabrir > 0 ? $idClienteReabrir : null,
                $obsReabrir !== '' ? $obsReabrir : 'Treinamento enviado para pendências.'
            ]);

            $pdo->commit();
            header("Location: treinamentos.php?mostrar_todos=1&msg=" . urlencode("Treinamento #$id enviado para pendências com sucesso.") . "&tipo=success");
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header("Location: treinamentos.php?mostrar_todos=1&msg=" . urlencode("Erro ao enviar treinamento: " . $e->getMessage()) . "&tipo=danger");
            exit;
        }
    }
}

// Lógica para Reativar Treinamento
if (isset($_GET['reativar_treinamento'])) {
    $id = (int) $_GET['reativar_treinamento'];
    if ($id > 0) {
        try {
            $stmt = $pdo->prepare("UPDATE treinamentos SET status = 'PENDENTE' WHERE id_treinamento = ? AND UPPER(TRIM(status)) NOT IN ('PENDENTE')");
            $stmt->execute([$id]);
            header("Location: treinamentos.php?mostrar_todos=1&msg=" . urlencode("Treinamento reativado com sucesso!") . "&tipo=success");
            exit;
        } catch (Throwable $e) {
            header("Location: treinamentos.php?mostrar_todos=1&msg=" . urlencode("Erro ao reativar treinamento: " . $e->getMessage()) . "&tipo=danger");
            exit;
        }
    }
}

// Lógica para Deletar
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];

    // Deletar também no Google Agenda (se existir)
    try {
        $stmt_google = $pdo->prepare("SELECT google_event_id FROM treinamentos WHERE id_treinamento = ?");
        $stmt_google->execute([$id]);
        $treinamento_google = $stmt_google->fetch(PDO::FETCH_ASSOC);

        if ($treinamento_google && !empty($treinamento_google['google_event_id'])) {
            $google_event_id = $treinamento_google['google_event_id'];
            [$service, $erro] = criarServicoGoogleCalendarStatus();
            if ($service) {
                try {
                    $service->events->delete('primary', $google_event_id);
                } catch (Throwable $e) {
                    // Ignora erro caso o evento já tenha sido excluído ou ocorra outro problema
                }
            }
        }
    } catch (Throwable $e) {
        // Continua a exclusão local mesmo se houver erro ao conectar ou consultar
    }

    $stmt = $pdo->prepare("DELETE FROM treinamentos WHERE id_treinamento = ?");
    $stmt->execute([$id]);
    header("Location: treinamentos.php?msg=" . urlencode("Removido com sucesso"));
    exit;
}

// Lógica para Adicionar/Editar
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['importar_agendamento_api'])) {
        $idEventoApi = filter_var($_POST['api_agenda_id'] ?? null, FILTER_VALIDATE_INT);
        $retornoImportacao = 'treinamentos.php';

        try {
            if (!$integracaoAgendaApiDisponivel || !$idEventoApi || $idEventoApi < 1) {
                throw new RuntimeException('A integração da agenda não está disponível ou o evento é inválido.');
            }

            $stmtExistenteApi = $pdo->prepare("SELECT id_treinamento FROM treinamentos WHERE gestaopro_agenda_usuario = 53 AND gestaopro_agenda_id = ? LIMIT 1");
            $stmtExistenteApi->execute([$idEventoApi]);
            $idLocalExistente = (int) ($stmtExistenteApi->fetchColumn() ?: 0);
            if ($idLocalExistente > 0) {
                throw new RuntimeException("Este agendamento já foi salvo no sistema como treinamento local #{$idLocalExistente}.");
            }

            $arquivoCacheAgenda = __DIR__ . '/logs/gp_cache_mesa_53_agenda.json';
            if (!is_file($arquivoCacheAgenda)) {
                throw new RuntimeException('Atualize a agenda da API antes de importar este agendamento.');
            }
            $cacheAgenda = json_decode((string) file_get_contents($arquivoCacheAgenda), true);
            $eventoApi = null;
            foreach (($cacheAgenda['agenda'] ?? []) as $itemAgenda) {
                if ((string) ($itemAgenda['ID'] ?? '') === (string) $idEventoApi) {
                    $eventoApi = $itemAgenda;
                    break;
                }
            }
            if (!$eventoApi || stripos((string) ($eventoApi['TIPOACOMP'] ?? ''), 'TREINAMENTO') === false) {
                throw new RuntimeException('O treinamento não foi encontrado na última leitura da agenda. Atualize a lista e tente novamente.');
            }
            if (strtoupper(trim((string) ($eventoApi['PENDENTE'] ?? ''))) === 'F') {
                throw new RuntimeException('Este treinamento foi encerrado na agenda da API e não pode ser importado.');
            }

            $idClienteLocalEscolhido = filter_var($_POST['id_cliente_local_api'] ?? null, FILTER_VALIDATE_INT);
            if ($idClienteLocalEscolhido && $idClienteLocalEscolhido > 0) {
                $stmtClienteEscolhido = $pdo->prepare('SELECT id_cliente FROM clientes WHERE id_cliente = ? LIMIT 1');
                $stmtClienteEscolhido->execute([$idClienteLocalEscolhido]);
                $idClienteLocal = (int) ($stmtClienteEscolhido->fetchColumn() ?: 0);
                if ($idClienteLocal < 1) {
                    throw new RuntimeException('Selecione um cliente válido da base local.');
                }
            } else {
                $idClienteApi = trim((string) ($eventoApi['ID_CLIENTE'] ?? ''));
                if ($idClienteApi === '') {
                    throw new RuntimeException('Selecione o cliente local que ficará vinculado ao treinamento.');
                }
                $stmtClienteApi = $pdo->prepare('SELECT id_cliente FROM clientes WHERE ID_CLIENTE_API = ? LIMIT 2');
                $stmtClienteApi->execute([$idClienteApi]);
                $clientesPorIdApi = $stmtClienteApi->fetchAll(PDO::FETCH_COLUMN);
                if (count($clientesPorIdApi) > 1) {
                    throw new RuntimeException('Há mais de um cadastro local com este ID de cliente da API. Corrija o vínculo antes de importar.');
                }
                $idClienteLocal = (int) ($clientesPorIdApi[0] ?? 0);
                if ($idClienteLocal < 1) {
                    $nomeClienteApi = trim((string) ($eventoApi['CLIENTE'] ?? ''));
                    $stmtClienteNome = $pdo->prepare('SELECT id_cliente FROM clientes WHERE UPPER(TRIM(fantasia)) = UPPER(TRIM(?)) LIMIT 2');
                    $stmtClienteNome->execute([$nomeClienteApi]);
                    $clientesPorNome = $stmtClienteNome->fetchAll(PDO::FETCH_COLUMN);
                    if (count($clientesPorNome) === 1) {
                        $idClienteLocal = (int) $clientesPorNome[0];
                    } elseif (count($clientesPorNome) > 1) {
                        throw new RuntimeException('Há mais de um cadastro local com o nome deste cliente. Vincule o ID da API ao cadastro correto antes de importar.');
                    } else {
                        throw new RuntimeException('Este cliente não está vinculado a um cadastro local. Selecione o cliente da base para importar o treinamento.');
                    }
                }
            }

            $idContatoApi = filter_var($_POST['id_contato_api'] ?? null, FILTER_VALIDATE_INT);
            $nomeContatoApi = '';
            if ($idContatoApi && $idContatoApi > 0) {
                $stmtContatoApi = $pdo->prepare('SELECT nome FROM contatos WHERE id_contato = ? AND id_cliente = ? LIMIT 1');
                $stmtContatoApi->execute([$idContatoApi, $idClienteLocal]);
                $nomeContatoApi = trim((string)($stmtContatoApi->fetchColumn() ?: ''));
                if ($nomeContatoApi === '') {
                    throw new RuntimeException('O contato selecionado não pertence ao cliente vinculado ao treinamento.');
                }
            } else {
                $idContatoApi = null;
            }

            $dataApi = trim((string) ($eventoApi['DATA'] ?? ''));
            $horaApi = trim((string) ($eventoApi['HORA'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataApi) || !preg_match('/^\d{1,2}:\d{2}$/', $horaApi)) {
                throw new RuntimeException('A data ou o horário informado pela API está inválido.');
            }
            $dataTreinamentoApi = normalizarDataTreinamento($dataApi . ' ' . $horaApi);
            if (!$dataTreinamentoApi) {
                throw new RuntimeException('Não foi possível interpretar a data e o horário do agendamento.');
            }
            if (existeConflitoHorarioTreinamento($pdo, $dataTreinamentoApi)) {
                throw new RuntimeException('Já existe um agendamento local nesse horário. O evento da API não foi importado para evitar duplicidade.');
            }

            $temaApi = trim((string)($_POST['tema_api'] ?? ''));
            if (!in_array($temaApi, $temasTreinamentoApi, true)) {
                throw new RuntimeException('Selecione um tema válido para o treinamento.');
            }

            $pdo->beginTransaction();
            $stmtInserirApi = $pdo->prepare(
                "INSERT INTO treinamentos
                    (id_cliente, id_contato, nome_contato, tema, status, data_treinamento, gestaopro_agenda_id, gestaopro_agenda_usuario)
                 VALUES (?, ?, ?, ?, 'PENDENTE', ?, ?, 53)"
            );
            $stmtInserirApi->execute([$idClienteLocal, $idContatoApi, $nomeContatoApi, $temaApi, $dataTreinamentoApi, $idEventoApi]);
            $idTreinamentoLocal = (int) $pdo->lastInsertId();
            $pdo->commit();

            $resultadoGoogle = sincronizarGoogleMeetAutomatico($pdo, $idTreinamentoLocal);
            if (!empty($resultadoGoogle['needs_auth']) && !empty($resultadoGoogle['auth_start_url'])) {
                header('Location: ' . $resultadoGoogle['auth_start_url']);
                exit;
            }

            if (!empty($resultadoGoogle['success'])) {
                $mensagemImportacao = "Agendamento API #{$idEventoApi} salvo como treinamento local #{$idTreinamentoLocal} e integrado ao Google Agenda.";
                $tipoImportacao = 'success';
            } else {
                $detalheGoogle = trim((string) ($resultadoGoogle['message'] ?? ''));
                $mensagemImportacao = "Agendamento salvo como treinamento local #{$idTreinamentoLocal}; integração Google pendente.";
                if ($detalheGoogle !== '') {
                    $mensagemImportacao .= ' ' . $detalheGoogle;
                }
                $tipoImportacao = 'warning';
            }
            $redirectParams = [
                'msg' => $mensagemImportacao,
                'tipo' => $tipoImportacao,
            ];
            if (!empty($resultadoGoogle['success']) && !empty($resultadoGoogle['google_agenda_link'])) {
                $redirectParams['open_google_agenda'] = trim((string) $resultadoGoogle['google_agenda_link']);
                $redirectParams['open_google_agenda_treinamento_id'] = $idTreinamentoLocal;
                $redirectParams['open_google_modal_novo'] = 1;
            } else {
                $redirectParams['open_google_modal_id'] = $idTreinamentoLocal;
            }
            header('Location: ' . $retornoImportacao . '?' . http_build_query($redirectParams));
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensagemImportacao = $e instanceof PDOException && (string) $e->getCode() === '23000'
                ? 'Este agendamento da API já foi importado.'
                : $e->getMessage();
            header('Location: ' . $retornoImportacao . '?msg=' . urlencode($mensagemImportacao) . '&tipo=warning');
            exit;
        }
    }

    if (isset($_POST['integrar_google_agendamento_api'])) {
        $idTreinamentoLocal = filter_var($_POST['id_treinamento_api'] ?? null, FILTER_VALIDATE_INT);
        $retornoImportacao = 'treinamentos.php';
        try {
            if (!$integracaoAgendaApiDisponivel || !$idTreinamentoLocal || $idTreinamentoLocal < 1) {
                throw new RuntimeException('Treinamento local inválido para integração Google.');
            }
            $stmtTreinamentoApi = $pdo->prepare("SELECT gestaopro_agenda_id FROM treinamentos WHERE id_treinamento = ? AND gestaopro_agenda_usuario = 53");
            $stmtTreinamentoApi->execute([$idTreinamentoLocal]);
            if (!$stmtTreinamentoApi->fetchColumn()) {
                throw new RuntimeException('O treinamento informado não veio da agenda da API.');
            }
            $resultadoGoogle = sincronizarGoogleMeetAutomatico($pdo, $idTreinamentoLocal);
            if (!empty($resultadoGoogle['needs_auth']) && !empty($resultadoGoogle['auth_start_url'])) {
                header('Location: ' . $resultadoGoogle['auth_start_url']);
                exit;
            }
            $sucessoGoogle = !empty($resultadoGoogle['success']);
            $mensagemImportacao = $sucessoGoogle
                ? "Treinamento local #{$idTreinamentoLocal} integrado ao Google Agenda."
                : 'Não foi possível integrar ao Google Agenda: ' . ($resultadoGoogle['message'] ?? 'erro desconhecido');
            header('Location: ' . $retornoImportacao . '?msg=' . urlencode($mensagemImportacao) . '&tipo=' . ($sucessoGoogle ? 'success' : 'warning'));
            exit;
        } catch (Throwable $e) {
            header('Location: ' . $retornoImportacao . '?msg=' . urlencode($e->getMessage()) . '&tipo=warning');
            exit;
        }
    }

    if (isset($_POST['confirmar_encerramento'])) {
        $id = (int) ($_POST['id_treinamento'] ?? 0);
        $obs = trim((string) ($_POST['observacoes'] ?? ''));
        $solicitouMaterial = trim((string) ($_POST['solicitou_material'] ?? ''));
        $temaMaterial = trim((string) ($_POST['tema_material'] ?? ''));
        $temPendencia = trim((string) ($_POST['tem_pendencia'] ?? ''));
        $tipoPendencia = null;
        if ($temPendencia === 'sim') {
            $tipoPendencia = 'COM_PENDENCIA';
        } elseif ($temPendencia === 'nao') {
            $tipoPendencia = 'SEM_PENDENCIA';
        }
        $data_hoje = date('Y-m-d H:i:s');

        if ($id <= 0 || $obs === '' || $tipoPendencia === null || !in_array($solicitouMaterial, ['sim', 'nao'], true) || ($solicitouMaterial === 'sim' && $temaMaterial === '')) {
            header("Location: treinamentos.php?msg=" . urlencode("Preencha os campos obrigatorios para encerrar o treinamento.") . "&tipo=warning");
            exit;
        }

        $colunaMarcacaoDisponivel = garantirColunaMarcacaoPendencia($pdo);
        $colunaRealizadoDisponivel = garantirColunaTreinamentoRealizado($pdo);
        $tabelaPendenciasDisponivel = garantirTabelaPendenciasTreinamentos($pdo);
        $tabelaMateriaisDisponivel = garantirTabelaMateriaisTreinamentos($pdo);
        $mensagemRetorno = "Treinamento encerrado com sucesso.";

        $treinamentoRealizado = isset($_POST['treinamento_realizado']) && $_POST['treinamento_realizado'] === 'nao' ? 0 : 1;

        try {
            $pdo->beginTransaction();

            if ($colunaMarcacaoDisponivel && $colunaRealizadoDisponivel) {
                $stmt = $pdo->prepare("UPDATE treinamentos SET status = 'Resolvido', treinamento_realizado = ?, data_treinamento_encerrado = ?, observacoes = ?, tipo_pendencia_encerramento = ? WHERE id_treinamento = ?");
                $stmt->execute([$treinamentoRealizado, $data_hoje, $obs, $tipoPendencia, $id]);
            } elseif ($colunaMarcacaoDisponivel) {
                $stmt = $pdo->prepare("UPDATE treinamentos SET status = 'Resolvido', data_treinamento_encerrado = ?, observacoes = ?, tipo_pendencia_encerramento = ? WHERE id_treinamento = ?");
                $stmt->execute([$data_hoje, $obs, $tipoPendencia, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE treinamentos SET status = 'Resolvido', data_treinamento_encerrado = ?, observacoes = ? WHERE id_treinamento = ?");
                $stmt->execute([$data_hoje, $obs, $id]);
            }

            $stmtCliente = $pdo->prepare("SELECT id_cliente FROM treinamentos WHERE id_treinamento = ?");
            $stmtCliente->execute([$id]);
            $treinoCliente = $stmtCliente->fetchColumn();
            $idCliente = (int) ($treinoCliente ?: 0);

            if ($solicitouMaterial === 'sim') {
                if (!$tabelaMateriaisDisponivel) {
                    throw new RuntimeException('Não foi possível preparar a lista de materiais solicitados.');
                }
                $stmtNome = $pdo->prepare("SELECT fantasia FROM clientes WHERE id_cliente = ?");
                $stmtNome->execute([$idCliente]);
                $nomeClienteMaterial = trim((string) ($stmtNome->fetchColumn() ?: 'Cliente'));
                $stmtMaterial = $pdo->prepare(
                    "INSERT INTO materiais_treinamentos
                        (id_treinamento, id_cliente, cliente_nome, tema_solicitado, data_solicitacao, status_material, data_envio)
                     VALUES (?, ?, ?, ?, ?, 'ABERTO', NULL)
                     ON DUPLICATE KEY UPDATE
                        id_cliente = VALUES(id_cliente), cliente_nome = VALUES(cliente_nome),
                        tema_solicitado = VALUES(tema_solicitado), data_solicitacao = VALUES(data_solicitacao),
                        status_material = 'ABERTO', data_envio = NULL"
                );
                $stmtMaterial->execute([$id, $idCliente > 0 ? $idCliente : null, $nomeClienteMaterial, $temaMaterial, $data_hoje]);
            }

            if ($tipoPendencia === 'COM_PENDENCIA' && $tabelaPendenciasDisponivel) {
                $stmtPendencia = $pdo->prepare(
                    "INSERT INTO pendencias_treinamentos
                        (id_treinamento, id_cliente, status_pendencia, observacao_finalizacao, observacao_conclusao, data_criacao, data_atualizacao, data_conclusao)
                     VALUES (?, ?, 'ABERTA', ?, NULL, ?, NULL, NULL)
                     ON DUPLICATE KEY UPDATE
                        id_cliente = VALUES(id_cliente),
                        status_pendencia = 'ABERTA',
                        observacao_finalizacao = VALUES(observacao_finalizacao),
                        observacao_conclusao = NULL,
                        data_atualizacao = VALUES(data_criacao),
                        data_conclusao = NULL"
                );
                $stmtPendencia->execute([
                    $id,
                    $idCliente > 0 ? $idCliente : null,
                    $obs,
                    $data_hoje
                ]);
            } elseif ($tipoPendencia === 'SEM_PENDENCIA' && $tabelaPendenciasDisponivel) {
                $stmtPendencia = $pdo->prepare(
                    "UPDATE pendencias_treinamentos
                     SET status_pendencia = 'CONCLUIDA',
                         data_conclusao = ?,
                         data_atualizacao = ?,
                         observacao_conclusao = COALESCE(observacao_conclusao, 'Encerrado sem pendencia no treinamento.')
                     WHERE id_treinamento = ? AND status_pendencia = 'ABERTA'"
                );
                $stmtPendencia->execute([$data_hoje, $data_hoje, $id]);
            }

            $pdo->commit();
            header("Location: treinamentos.php?msg=" . urlencode($mensagemRetorno) . "&tipo=success");
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header("Location: treinamentos.php?msg=" . urlencode("Erro ao encerrar treinamento: " . $e->getMessage()) . "&tipo=danger");
            exit;
        }
    }

    if (isset($_POST['salvar_link_google'])) {
        $id = $_POST['id_treinamento'] ?? null;
        $google_event_link_input = trim((string) ($_POST['google_event_link'] ?? ''));
        $mensagem_retorno = "Link do Google Agenda salvo com sucesso";

        if (!empty($id)) {
            [$salvou, $erro] = salvarGoogleAgendaLink($pdo, $id, $google_event_link_input);
            if (!$salvou) {
                $mensagem_retorno = "Link Google Agenda não salvo: " . $erro;
                header("Location: treinamentos.php?msg=" . urlencode($mensagem_retorno) . "&tipo=danger");
            } else {
                header("Location: treinamentos.php?msg=" . urlencode($mensagem_retorno) . "&tipo=success");
            }
        }
        exit;
    }

    $abrirGoogleAgendaLink = '';
    $abrirGoogleAgendaTreinamentoId = 0;
    $id_cliente = (int) ($_POST['id_cliente'] ?? 0);
    $id_contato = (int) ($_POST['id_contato'] ?? 0);
    $nome_contato = '';
    if ($id_contato > 0) {
        $stmtContato = $pdo->prepare('SELECT nome FROM contatos WHERE id_contato = ? AND id_cliente = ? LIMIT 1');
        $stmtContato->execute([$id_contato, $id_cliente]);
        $nome_contato = trim((string) ($stmtContato->fetchColumn() ?: ''));
        if ($nome_contato === '') {
            $id_contato = null;
        }
    } else {
        $id_contato = null;
    }
    $tema = $_POST['tema'];
    $status = 'PENDENTE';
    if (isset($_POST['status']) && trim((string) $_POST['status']) !== '') {
        $status = strtoupper(trim((string) $_POST['status']));
    }
    if ($status !== 'PENDENTE') {
        $status = 'PENDENTE';
    }
    $data_treinamento = !empty($_POST['data_treinamento']) ? normalizarDataTreinamento($_POST['data_treinamento']) : null;
    $id_treinamento_atual = isset($_POST['id_treinamento']) ? (int) $_POST['id_treinamento'] : 0;
    $has_google_event_link = array_key_exists('google_event_link', $_POST);
    $has_google_agenda_link = array_key_exists('google_agenda_link', $_POST);
    $google_event_link = $has_google_event_link && !empty($_POST['google_event_link']) ? trim($_POST['google_event_link']) : null;
    $google_agenda_link = $has_google_agenda_link && !empty($_POST['google_agenda_link']) ? trim($_POST['google_agenda_link']) : null;
    $tem_coluna_google_agenda = treinamentosTemColuna($pdo, 'google_agenda_link');

    if (!empty($data_treinamento) && existeConflitoHorarioTreinamento($pdo, $data_treinamento, $id_treinamento_atual)) {
        $dataFormatada = date('d/m/Y H:i', strtotime($data_treinamento));
        $msgConflito = "Ja existe treinamento agendado para {$dataFormatada}. Escolha outra data/hora.";
        header("Location: treinamentos.php?msg=" . urlencode($msgConflito) . "&tipo=warning");
        exit;
    }

    if (isset($_POST['id_treinamento']) && !empty($_POST['id_treinamento'])) {

        // --- 1. ATUALIZAÇÃO DE TREINAMENTO EXISTENTE ---
        $status = 'PENDENTE';
        if (isset($_POST['status']) && trim((string) $_POST['status']) !== '') {
            $status = strtoupper(trim((string) $_POST['status']));
        }
        if ($status !== 'PENDENTE') {
            $status = 'PENDENTE';
        }

        $campos_update = [
            "id_cliente=?",
            "id_contato=?",
            "nome_contato=?",
            "tema=?",
            "status=?",
            "data_treinamento=?"
        ];
        $params_update = [$id_cliente, $id_contato, $nome_contato, $tema, $status, $data_treinamento];

        if ($has_google_event_link) {
            $campos_update[] = "google_event_link=?";
            $params_update[] = $google_event_link;
        }
        if ($has_google_agenda_link && $tem_coluna_google_agenda) {
            $campos_update[] = "google_agenda_link=?";
            $params_update[] = $google_agenda_link;
        }

        $params_update[] = $_POST['id_treinamento'];
        $stmt_up = $pdo->prepare("UPDATE treinamentos SET " . implode(", ", $campos_update) . " WHERE id_treinamento=?");
        $stmt_up->execute($params_update);
        $msg = "Treinamento atualizado com sucesso";
        $abrirGoogleAgendaTreinamentoId = (int) $_POST['id_treinamento'];

        $redirectUrl = "treinamentos.php?msg=" . urlencode($msg) . "&tipo=success";
        header("Location: " . $redirectUrl);
        exit;

    } elseif (isset($_POST['action']) && $_POST['action'] === 'save_client_observation') {
        // --- 2. SALVAR NOVO HISTÓRICO (OBSERVAÇÃO) ---
        $id_c = (int) $_POST['id_cliente'];
        $titulo = $_POST['titulo'] ?? 'Observação Geral';
        $conteudo = $_POST['conteudo'] ?? '';
        $tipo = $_POST['tipo'] ?? 'INFORMAÇÃO';
        $tags = $_POST['tags'] ?? '';
        $autor = $_POST['autor'] ?: 'Sistema';

        if ($id_c > 0) {
            $stmtObsAdd = $pdo->prepare("INSERT INTO observacoes_cliente (id_cliente, titulo, conteudo, tipo, tags, registrado_por) VALUES (?, ?, ?, ?, ?, ?)");
            $stmtObsAdd->execute([$id_c, $titulo, $conteudo, $tipo, $tags, $autor]);

            header("Location: treinamentos.php?msg=Historico+registrado+com+sucesso&id_cliente_ref=$id_c");
            exit;
        }
    } else {
        // --- 3. INSERÇÃO DE NOVO TREINAMENTO ---
        $colunas_insert = ["id_cliente", "id_contato", "nome_contato", "tema", "status", "data_treinamento", "google_event_link"];
        $params_insert = [$id_cliente, $id_contato, $nome_contato, $tema, $status, $data_treinamento, $google_event_link];

        if ($has_google_agenda_link && $tem_coluna_google_agenda) {
            $colunas_insert[] = "google_agenda_link";
            $params_insert[] = $google_agenda_link;
        }

        $placeholders = implode(", ", array_fill(0, count($colunas_insert), "?"));
        $stmt_ins = $pdo->prepare("INSERT INTO treinamentos (" . implode(", ", $colunas_insert) . ") VALUES ($placeholders)");
        $stmt_ins->execute($params_insert);
        $novo_id_treinamento = (int) $pdo->lastInsertId();

        $syncResult = ['success' => false];
        $manual_link_provided = (!empty($google_event_link) || !empty($google_agenda_link));

        if (!$manual_link_provided) {
            $syncResult = sincronizarGoogleMeetAutomatico($pdo, $novo_id_treinamento);
        }

        if (!$manual_link_provided && !empty($syncResult['needs_auth']) && !empty($syncResult['auth_start_url'])) {
            header("Location: " . $syncResult['auth_start_url']);
            exit;
        }

        $forcarModalGoogle = false;

        if ($manual_link_provided) {
            $msg = "Treinamento adicionado com link salvo manualmente";
        } elseif (!empty($syncResult['success'])) {
            $msg = "Treinamento adicionado e sincronizado com Google Meet";
            if (!empty($syncResult['google_agenda_link'])) {
                $abrirGoogleAgendaLink = trim((string) $syncResult['google_agenda_link']);
                $abrirGoogleAgendaTreinamentoId = $novo_id_treinamento;
            }
        } elseif (!empty($syncResult['message'])) {
            $msg = "Treinamento adicionado. Link Google Meet não gerado: " . $syncResult['message'];
            $forcarModalGoogle = true;
            $abrirGoogleAgendaTreinamentoId = $novo_id_treinamento;
        } else {
            $msg = "Treinamento adicionado com sucesso";
            $forcarModalGoogle = true;
            $abrirGoogleAgendaTreinamentoId = $novo_id_treinamento;
        }

        $tipo_msg = $forcarModalGoogle ? "warning" : "success";
        $redirectUrl = "treinamentos.php?msg=" . urlencode($msg) . "&tipo=" . $tipo_msg;

        if ($abrirGoogleAgendaLink !== '') {
            $redirectUrl .= "&open_google_agenda=" . urlencode($abrirGoogleAgendaLink);
            $redirectUrl .= "&open_google_agenda_treinamento_id=" . (int) $abrirGoogleAgendaTreinamentoId;
            $redirectUrl .= "&open_google_modal_novo=1";
        } elseif ($forcarModalGoogle && $abrirGoogleAgendaTreinamentoId > 0) {
            $redirectUrl .= "&open_google_modal_id=" . (int) $abrirGoogleAgendaTreinamentoId;
        }

        header("Location: " . $redirectUrl);
        exit;
    }
}

// --- ENDPOINT PARA BUSCAR OBSERVAÇÕES VIA AJAX (GET) ---
if (isset($_GET['get_observations']) && isset($_GET['id_cliente'])) {
    $id_c = (int) $_GET['id_cliente'];

    // Observações normais de CRM
    $stmtAjax = $pdo->prepare("SELECT * FROM observacoes_cliente WHERE id_cliente = ? ORDER BY data_observacao DESC");
    $stmtAjax->execute([$id_c]);
    $obs_cliente = $stmtAjax->fetchAll(PDO::FETCH_ASSOC);

    // Observações (relatório) de fechamento de treinamentos
    $stmtTreinamentos = $pdo->prepare("SELECT id_treinamento, tema, observacoes, data_treinamento_encerrado, data_treinamento, tipo_pendencia_encerramento FROM treinamentos WHERE id_cliente = ? AND UPPER(status) = 'RESOLVIDO' AND observacoes IS NOT NULL AND TRIM(observacoes) != ''");
    $stmtTreinamentos->execute([$id_c]);
    $treinamentos_encerrados = $stmtTreinamentos->fetchAll(PDO::FETCH_ASSOC);

    $todas_obs = [];
    foreach ($obs_cliente as $obs) {
        $todas_obs[] = [
            'id' => 'obs_' . $obs['id_observacao'],
            'titulo' => $obs['titulo'],
            'conteudo' => $obs['conteudo'],
            'tipo' => $obs['tipo'],
            'data_observacao' => $obs['data_observacao'],
            'registrado_por' => $obs['registrado_por']
        ];
    }

    foreach ($treinamentos_encerrados as $t) {
        // Usa a data de encerramento se existir, senão a data original do treinamento
        $data_obs = !empty($t['data_treinamento_encerrado']) ? $t['data_treinamento_encerrado'] : $t['data_treinamento'];
        if (!$data_obs)
            $data_obs = date('Y-m-d H:i:s'); // fallback de segurança

        $tipoPendencia = trim((string) ($t['tipo_pendencia_encerramento'] ?? ''));
        $tipoEncerramento = strtoupper($tipoPendencia) === 'COM_PENDENCIA' ? 'Com Pendência' : 'Sem Pendência';

        $todas_obs[] = [
            'id' => 'trein_' . $t['id_treinamento'],
            'titulo' => 'Treinamento Encerrado: ' . $t['tema'],
            'conteudo' => $t['observacoes'],
            'tipo' => 'ATUALIZAÇÃO',
            'data_observacao' => $data_obs,
            'registrado_por' => 'Sistema (Encerramento)',
            'tipo_encerramento' => $tipoEncerramento
        ];
    }

    // Ordenar do mais recente para o mais antigo cronologicamente
    usort($todas_obs, function ($a, $b) {
        return strtotime($b['data_observacao']) - strtotime($a['data_observacao']);
    });

    header('Content-Type: application/json');
    echo json_encode($todas_obs);
    exit;
}

// --- ENDPOINT PARA O FULLCALENDAR ---
if (isset($_GET['api_calendario'])) {
    $sql_cal = "SELECT t.id_treinamento as id, t.tema, t.data_treinamento as start, 
                       DATE_ADD(t.data_treinamento, INTERVAL 1 HOUR) as end,
                       t.status, c.fantasia as cliente, c.status as cliente_status, c.data_fim as cliente_data_fim, co.nome as contato, co.telefone_ddd as telefone 
                FROM treinamentos t 
                LEFT JOIN clientes c ON t.id_cliente = c.id_cliente 
                LEFT JOIN contatos co ON t.id_contato = co.id_contato
                WHERE t.data_treinamento IS NOT NULL";

    // Filtro por cliente na query do calendário
    $filtro_cliente_cal = $_GET['filtro_cliente'] ?? '';
    $params_cal = [];
    if (!empty($filtro_cliente_cal)) {
        $sql_cal .= " AND c.fantasia LIKE ?";
        $params_cal[] = "%{$filtro_cliente_cal}%";
    }

    $stmtCal = $pdo->prepare($sql_cal);
    $stmtCal->execute($params_cal);

    $events = [];
    foreach ($stmtCal->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $isResolvido = (strtoupper($row['status']) === 'RESOLVIDO');
        // Cores do sistema: verde para resolvido, azul para pendente
        $color = $isResolvido ? '#10b981' : '#4361ee';

        $cliente_exibicao_cal = formatarNomeClienteExibicao($row['cliente'] ?? '', $row['cliente_status'] ?? null, $row['cliente_data_fim'] ?? null);

        // Forçamos o cliente em caixa alta para o título
        $title = mb_convert_case($cliente_exibicao_cal, MB_CASE_UPPER, "UTF-8");

        $events[] = [
            'id' => $row['id'],
            'title' => trim((string) $title),
            'start' => $row['start'],
            'end' => $row['end'],
            'backgroundColor' => $color,
            'borderColor' => 'transparent',
            'textColor' => '#ffffff',
            'extendedProps' => [
                'tema' => $row['tema'],
                'contato' => $row['contato'],
                'telefone' => $row['telefone'],
                'status' => $row['status'],
                'cliente' => $cliente_exibicao_cal
            ]
        ];
    }
    header('Content-Type: application/json');
    echo json_encode($events);
    exit;
}




$open_google_agenda = '';
$open_google_agenda_treinamento_id = 0;
if (!empty($_GET['open_google_agenda'])) {
    $open_google_agenda_candidate = trim((string) $_GET['open_google_agenda']);
    if (filter_var($open_google_agenda_candidate, FILTER_VALIDATE_URL)) {
        $parsedAgendaUrl = parse_url($open_google_agenda_candidate);
        $agendaScheme = strtolower((string) ($parsedAgendaUrl['scheme'] ?? ''));
        $agendaHost = strtolower((string) ($parsedAgendaUrl['host'] ?? ''));
        $agendaPath = (string) ($parsedAgendaUrl['path'] ?? '');

        $hostValido = in_array($agendaHost, ['calendar.google.com', 'www.google.com', 'google.com'], true);
        $pathValido = ($agendaHost === 'calendar.google.com') || (stripos($agendaPath, '/calendar/') === 0);

        if ($agendaScheme === 'https' && $hostValido && $pathValido) {
            $open_google_agenda = $open_google_agenda_candidate;
        }
    }
}
if (!empty($_GET['open_google_agenda_treinamento_id'])) {
    $open_google_agenda_treinamento_id = (int) $_GET['open_google_agenda_treinamento_id'];
}

// Visualização (lista ou calendario)
$view_mode = $_GET['view'] ?? 'list';

// Ordenação: a visão completa inicia pelos treinamentos mais recentes.
$ordenacao = isset($_GET['ordenacao']) ? $_GET['ordenacao'] : ($mostrar_todos ? 'id_treinamento' : 'data_treinamento');
$direcao = isset($_GET['direcao']) ? $_GET['direcao'] : ($mostrar_todos ? 'desc' : 'asc');

// Validação da ordenação para segurança
$colunas_permitidas = ['id_treinamento', 'cliente_nome', 'data_treinamento', 'tema', 'status'];
$ordenacao = in_array($ordenacao, $colunas_permitidas) ? $ordenacao : 'data_treinamento';
$direcao = $direcao === 'desc' ? 'desc' : 'asc';

// Paginação
$por_pagina = 20;
$pagina = isset($_GET['pagina']) ? max(1, intval($_GET['pagina'])) : 1;
$offset = ($pagina - 1) * $por_pagina;

// Query principal com contagem para paginação
$sql_base = "
    SELECT t.*, c.fantasia as cliente_nome, c.id_cliente_api, c.status as cliente_status, c.data_fim as cliente_data_fim, c.servidor, co.nome as contato_nome, co.telefone_ddd as contato_telefone, c.vendedor, c.num_licencas, c.data_inicio, c.data_fim, c.recursos, c.anexo, c.chamados, c.link_videos, c.emitir_nf, c.configurado, c.tipo_nf, c.usar_tef, c.tef_configurado, c.emitir_boleto, c.boleto_configurado
    FROM treinamentos t
    LEFT JOIN clientes c ON t.id_cliente = c.id_cliente
    LEFT JOIN contatos co ON t.id_contato = co.id_contato
";

$sql_contagem = "
    SELECT COUNT(*) as total 
    FROM treinamentos t
    LEFT JOIN clientes c ON t.id_cliente = c.id_cliente
    LEFT JOIN contatos co ON t.id_contato = co.id_contato
";

if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
    $sql_base .= " " . $where_clause;
    $sql_contagem .= " " . $where_clause;
}

// Executar contagem
$stmt_contagem = $pdo->prepare($sql_contagem);
$stmt_contagem->execute($params);
$total_registros = $stmt_contagem->fetchColumn();

// Calcular total de páginas
$total_paginas = ceil($total_registros / $por_pagina);

// Adicionar ordenação e paginação à query principal
$ordenacao_sql = '';
switch ($ordenacao) {
    case 'cliente_nome':
        $ordenacao_sql = 'c.fantasia';
        break;
    default:
        $ordenacao_sql = 't.' . $ordenacao;
}

// Usar placeholders ? para paginação também
$sql_base .= " ORDER BY $ordenacao_sql $direcao LIMIT ?, ?";

// Adicionar parâmetros de paginação ao array
$params[] = $offset;
$params[] = $por_pagina;

// Preparar e executar query principal
$stmt = $pdo->prepare($sql_base);
$stmt->execute($params);
$treinamentos = $stmt->fetchAll();
$status_convites = obterStatusConvitesGoogle($treinamentos);
$hoje_data = date('Y-m-d');

$total_resultados = count($treinamentos);

$clientes_list = $pdo->query("
    SELECT id_cliente, fantasia, data_fim, recursos 
    FROM clientes 
    ORDER BY fantasia ASC
")->fetchAll();

// --- PERFORMANCE DE REALIZAÇÃO POR CLIENTE (Para Taxa Histórica) ---
$sql_performance_cliente = "
    SELECT 
        id_cliente,
        SUM(CASE WHEN UPPER(status) IN ('REALIZADO', 'RESOLVIDO') AND (treinamento_realizado = 1 OR treinamento_realizado IS NULL) THEN 1 ELSE 0 END) AS realizados,
        SUM(CASE WHEN UPPER(status) IN ('REALIZADO', 'RESOLVIDO') THEN 1 ELSE 0 END) AS total
    FROM treinamentos
    WHERE id_cliente IS NOT NULL
    GROUP BY id_cliente
";
$stmt_perf = $pdo->query($sql_performance_cliente);
$taxas_clientes = [];
foreach ($stmt_perf->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $total = (int)$row['total'];
    $realizados = (int)$row['realizados'];
    $taxas_clientes[$row['id_cliente']] = $total > 0 ? round(($realizados / $total) * 100, 1) : 0;
}

// --- AUTONOMIA MEDIA DO SCORECARD (somente modulos utilizados) ---
$autonomia_clientes = [];
try {
    $stmtAutonomia = $pdo->query("SELECT id_cliente,
                                         ROUND(AVG(CASE
                                             WHEN uso_real > 0 THEN ((uso_real - operacoes_suporte) / uso_real) * 100
                                             ELSE 0
                                         END), 1) AS autonomia_media
                                  FROM treinamento_efetivo_cliente
                                  WHERE utiliza_modulo = 1
                                  GROUP BY id_cliente");
    foreach ($stmtAutonomia->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $autonomia_clientes[(int) $row['id_cliente']] = (float) $row['autonomia_media'];
    }
} catch (Throwable $e) {
    // A tabela pode ainda nao existir para instalacoes que nao abriram a avaliacao efetiva.
}


include 'header.php';
?>

<style>
    /* // Design System Clean & Modern (Perplexity Style) */
    :root {
        --glass-bg: rgba(255, 255, 255, 0.03);
        --glass-border: rgba(255, 255, 255, 0.08);
    }

    [data-theme="dark"] {
        --bg-body: #0d0e12;
        --bg-card: #14151a;
        --border-color: #2b2e35;
        --text-main: #e2e8f0;
        --text-muted: #94a3b8;
        --primary-light: rgba(67, 97, 238, 0.15);
        --warning-light: rgba(255, 193, 7, 0.1);
        --danger-light: rgba(220, 53, 69, 0.1);
        --info-light: rgba(13, 202, 240, 0.1);
    }

    /* License Badges Styles */
    .badge-license {
        display: flex;
        align-items: center;
        gap: 4px;
        padding: 0.35rem 0.65rem;
        font-size: 0.72rem;
        font-weight: 800;
        border-radius: 50px;
        border: 1px solid transparent;
    }

    .badge-license-1 {
        background: #fff7ed;
        color: #c2410c;
        border-color: #fdba74;
        font-weight: 900;
        box-shadow: 0 0 10px rgba(249, 115, 22, 0.1);
        transform: scale(1.02);
        /* Leve destaque de escala */
    }

    [data-theme="dark"] .badge-license-1 {
        background: rgba(249, 115, 22, 0.25);
        color: #ffd8a8;
        border-color: rgba(249, 115, 22, 0.5);
        box-shadow: 0 0 15px rgba(249, 115, 22, 0.15);
    }

    .badge-license-2 {
        background: rgba(111, 66, 193, 0.1);
        color: #6f42c1;
        border-color: rgba(111, 66, 193, 0.2);
    }

    [data-theme="dark"] .badge-license-2 {
        background: rgba(111, 66, 193, 0.2);
        color: #a389f4;
        border-color: rgba(111, 66, 193, 0.35);
    }

    .badge-license-3 {
        background: rgba(16, 185, 129, 0.1);
        color: #10b981;
        border-color: rgba(16, 185, 129, 0.2);
    }

    [data-theme="dark"] .badge-license-3 {
        background: rgba(16, 185, 129, 0.2);
        color: #34d399;
        border-color: rgba(16, 185, 129, 0.35);
    }

    /* Client Status Badges */
    .client-badge-soft {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.72rem;
        font-weight: 800;
        padding: 0.35rem 0.75rem;
        border-radius: 50px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    .treinamento-autonomia-completa > td {
        background-color: #dcfce7 !important;
        color: #166534 !important;
        border-top-color: #86efac !important;
        border-bottom-color: #86efac !important;
    }

    .treinamento-autonomia-completa .text-dark,
    .treinamento-autonomia-completa .text-muted,
    .treinamento-autonomia-completa .fw-bold {
        color: #166534 !important;
    }

    [data-theme="dark"] .treinamento-autonomia-completa > td {
        background-color: #14532d !important;
        color: #dcfce7 !important;
        border-top-color: #4ade80 !important;
        border-bottom-color: #4ade80 !important;
    }

    [data-theme="dark"] .treinamento-autonomia-completa .text-dark,
    [data-theme="dark"] .treinamento-autonomia-completa .text-muted,
    [data-theme="dark"] .treinamento-autonomia-completa .fw-bold {
        color: #dcfce7 !important;
    }

    /* Page Header - Simplificado */
    .modern-header {
        padding: 1rem 0 2rem 0;
        border-bottom: 1px solid var(--border-color);
        margin-bottom: 2rem;
    }

    .title-accent {
        color: var(--primary);
        background: linear-gradient(120deg, var(--primary), var(--purple));
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    /* Dashboard Cards - Refinados */
    .stats-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        padding: 1.25rem;
        transition: all 0.25s ease;
        height: 100%;
    }

    .stats-card:hover {
        border-color: var(--primary);
        transform: translateY(-3px);
    }

    .stats-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.4rem;
        margin-bottom: 1rem;
    }

    /* Table Style */
    .table-premium {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: 16px;
        overflow: hidden;
        margin-bottom: 3rem;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
    }

    .table-premium table {
        border-collapse: separate;
        border-spacing: 0;
        width: 100%;
    }

    .table-premium thead th {
        background: var(--bg-body);
        font-size: 0.75rem !important;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: var(--text-muted) !important;
        padding: 1rem 1rem;
        /* Espaçamento melhorado */
        border-bottom: 2px solid var(--border-color) !important;
        border-top: none;
    }

    .table-premium tbody tr {
        transition: all 0.2s ease;
    }

    .table-premium tbody tr:hover {
        background-color: var(--primary-light) !important;
    }

    .table-premium tbody td {
        padding: 1rem 1rem;
        /* Espaçamento melhorado */
        border-bottom: 1px solid var(--border-color) !important;
        font-size: 0.9rem;
        /* Fonte original */
        color: var(--text-main);
        vertical-align: middle;
    }

    /* Action Buttons Styling */
    .table-premium .btn-sm {
        padding: 0.25rem 0.4rem;
        border-radius: 6px;
    }

    /* Compactar colunas específicas */
    .col-mini {
        width: 1%;
        white-space: nowrap;
    }

    .col-recursos {
        max-width: 150px;
    }

    /* Animations */
    .gsap-reveal {
        opacity: 0;
        transform: translateY(15px);
    }

    #agenda-api-icone.spin {
        animation: agenda-api-spin 0.7s linear infinite;
        display: inline-block;
    }

    @keyframes agenda-api-spin {
        to { transform: rotate(360deg); }
    }

    .fw-800 {
        font-weight: 800;
    }

    /* Overrides para visibilidade de botões */
    .btn-outline-primary {
        border-color: var(--primary);
        color: var(--primary);
    }

    .btn-outline-primary:hover {
        background: var(--primary);
        color: #fff;
    }

    .btn-history-client {
        border-radius: 10px;
        transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        box-shadow: 0 4px 12px rgba(67, 97, 238, 0.08);
    }

    .btn-history-client:hover,
    .btn-history-client:focus-visible {
        transform: translateY(-8px);
        border-color: var(--primary);
        color: #fff;
        background-color: var(--primary);
        box-shadow: 0 15px 30px rgba(0, 0, 0, 0.28);
    }
    .billing-status { display: inline-flex; align-items: center; gap: .3rem; border-radius: 999px; padding: .25rem .55rem; font-size: .68rem; font-weight: 750; white-space: nowrap; }
    .billing-status-ok { color: #166534; background: #dcfce7; }
    .billing-status-pendente { color: #92400e; background: #fef3c7; }
    .billing-status-neutro { color: #475569; background: #e2e8f0; }
    [data-theme="dark"] .billing-status-ok { color: #bbf7d0; background: #14532d; }
    [data-theme="dark"] .billing-status-pendente { color: #fde68a; background: #78350f; }
    [data-theme="dark"] .billing-status-neutro { color: #cbd5e1; background: #334155; }
</style>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.2/gsap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.0/Sortable.min.js"></script>
<script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js'></script>
<script src='https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.11/locales/pt-br.global.min.js'></script>

<div class="container-fluid px-0">
    <!-- Modern Header -->
    <div class="modern-header d-flex justify-content-between align-items-end gsap-reveal">
        <div>
            <h2 class="fw-800 mb-0">Agenda de <span class="title-accent">Treinamentos</span></h2>
            <p class="text-muted small mb-0">Gestão de capacitação técnica dos clientes.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <!-- Botões de alternância de visualização -->
            <div class="bg-body p-1 rounded-3 d-flex border me-2">
                <a href="treinamentos.php?view=list&filtro_cliente=<?= urlencode($filtro_cliente) ?>"
                    class="btn btn-sm <?= $view_mode == 'list' ? 'btn-primary shadow-sm' : 'btn-link text-muted' ?> bx-button px-3">
                    <i class="bi bi-list"></i>
                </a>
                <a href="treinamentos.php?view=calendar&filtro_cliente=<?= urlencode($filtro_cliente) ?>"
                    class="btn btn-sm <?= $view_mode == 'calendar' ? 'btn-primary shadow-sm' : 'btn-link text-muted' ?> bx-button px-3">
                    <i class="bi bi-calendar3"></i>
                </a>
            </div>

            <button type="button" class="btn btn-outline-success px-4 fw-bold shadow-sm d-flex align-items-center"
                id="btn_copiar_disponibilidade" disabled>
                <i class="bi bi-whatsapp me-2"></i>Copiar Horas
            </button>
            <button class="btn btn-primary px-4 shadow-sm fw-bold" data-bs-toggle="modal"
                data-bs-target="#modalTreinamento">
                <i class="bi bi-calendar-plus me-2"></i>Novo Agendamento
            </button>
        </div>
    </div>

    <div class="d-flex justify-content-end align-items-center gap-2 mb-2">
        <span class="badge rounded-pill bg-light text-secondary border" id="agenda-api-atualizacao">Carregando agenda...</span>
        <button type="button" class="btn btn-sm btn-outline-primary" id="btn-atualizar-agenda-api">
            <i class="bi bi-arrow-clockwise me-1" id="agenda-api-icone"></i>Atualizar agenda do GestãoPRO
        </button>
    </div>

    <section class="card border-0 shadow-sm mb-4 gsap-reveal d-none" id="agenda-api-card" style="background: var(--bg-card); border-radius: 16px;">
        <div class="card-header bg-transparent border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 p-md-4">
            <div>
                <h5 class="fw-bold mb-1"><i class="bi bi-cloud-arrow-down me-2 text-primary"></i>Treinamentos agendados no GestãoPRO</h5>
                <div class="small text-muted">Agenda da API Master · usuário 53 · importe para o banco local e integre ao Google Agenda</div>
            </div>
        </div>
        <div class="px-3 px-md-4 pt-3 d-none" id="agenda-api-aviso"></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-3 ps-md-4">Data</th>
                        <th>Horário</th>
                        <th>Cliente</th>
                        <th>Descrição</th>
                        <th>Responsável</th>
                        <th class="text-end pe-3 pe-md-4">ID API</th>
                        <th class="text-end pe-3 pe-md-4">Integração</th>
                    </tr>
                </thead>
                <tbody id="agenda-api-linhas">
                    <tr><td colspan="7" class="text-center text-muted py-4">Consultando a agenda do usuário 53...</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <div class="modal fade" id="modalVincularContatoAgenda" tabindex="-1" aria-labelledby="tituloModalVincularContatoAgenda" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" class="modal-content border-0 shadow-lg" id="formVincularContatoAgenda" style="border-radius: 16px;">
                <div class="modal-header border-0 px-4 pt-4">
                    <h5 class="modal-title fw-bold" id="tituloModalVincularContatoAgenda"><i class="bi bi-person-check me-2 text-primary"></i>Vincular contato ao treinamento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body px-4">
                    <input type="hidden" name="api_agenda_id" id="agenda_contato_evento_id">
                    <div class="rounded-3 bg-light border p-3 mb-3">
                        <div class="fw-semibold" id="agenda_contato_cliente"></div>
                        <div class="small text-muted" id="agenda_contato_resumo"></div>
                    </div>
                    <label for="id_contato_api" class="form-label small fw-bold text-muted">Contato que ficará vinculado</label>
                    <div id="agenda_vincular_cliente_container" class="mb-3 d-none">
                        <label for="agenda_cliente_local_select" class="form-label small fw-bold text-muted">Vincular a qual cliente do sistema?</label>
                        <select id="agenda_cliente_local_select" class="form-select"><option value="">Selecione o cliente...</option></select>
                        <input type="hidden" name="id_cliente_local_api" id="agenda_cliente_local_hidden">
                    </div>
                    <select name="id_contato_api" id="id_contato_api" class="form-select" required><option value="">Selecione o contato...</option></select>
                    <div id="agenda_contato_sem_opcoes" class="form-text text-muted d-none mt-2">Contato opcional. Se não houver um contato adequado, o treinamento será salvo sem contato vinculado.</div>
                    <label for="tema_api" class="form-label small fw-bold text-muted mt-3">Tema do treinamento</label>
                    <select name="tema_api" id="tema_api" class="form-select" required>
                        <option value="">Selecione o tema...</option>
                        <?php foreach ($temasTreinamentoApi as $temaPermitido): ?>
                            <option value="<?= htmlspecialchars($temaPermitido, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($temaPermitido, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text mt-2">O convite do Google continuará sendo enviado a todos os contatos do cliente.</div>
                </div>
                <div class="modal-footer border-0 p-4 pt-2">
                    <button type="button" class="btn btn-light px-4 fw-semibold" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" name="importar_agendamento_api" value="1" id="btnConfirmarImportacaoAgenda" class="btn btn-success px-4 fw-bold"><i class="bi bi-cloud-arrow-down me-2"></i>Salvar + Google</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Alertas de Inatividade -->
    <!-- Listagem Principal -->

    <!-- Main Content Area -->
    <?php if ($view_mode === 'list'): ?>
        <div class="table-premium gsap-reveal">
            <div class="p-4 border-bottom d-flex justify-content-between align-items-center bg-white">
                <h5 class="fw-bold mb-0">Listagem de Treinamentos</h5>
                <div class="d-flex gap-2">
                    <a href="<?= $mostrar_todos ? 'treinamentos.php' : 'treinamentos.php?mostrar_todos=1&ordenacao=id_treinamento&direcao=desc' ?>" class="btn btn-sm btn-light border px-3">
                        <?= $mostrar_todos ? 'Ver Pendentes' : 'Ver Resolvidos' ?>
                    </a>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle"
                            data-bs-toggle="dropdown">Ordenar</button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                            <li><a class="dropdown-item py-2"
                                    href="treinamentos.php?ordenacao=data_treinamento&direcao=asc<?= $mostrar_todos ? '&mostrar_todos=1' : '' ?>"><i
                                        class="bi bi-calendar3 me-2"></i>Data</a></li>
                            <li><a class="dropdown-item py-2"
                                    href="treinamentos.php?ordenacao=cliente_nome&direcao=asc<?= $mostrar_todos ? '&mostrar_todos=1' : '' ?>"><i
                                        class="bi bi-building me-2"></i>Cliente</a></li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3 col-mini">
                                <a href="treinamentos.php?ordenacao=data_treinamento&direcao=<?= ($ordenacao == 'data_treinamento' && $direcao == 'asc') ? 'desc' : 'asc' ?>&filtro_cliente=<?= urlencode($filtro_cliente) ?><?= $mostrar_todos ? '&mostrar_todos=1' : '' ?>"
                                    class="text-decoration-none d-flex align-items-center">
                                    <span>Data</span>
                                    <?php if ($ordenacao == 'data_treinamento'): ?>
                                        <i
                                            class="bi bi-caret-<?= $direcao == 'asc' ? 'up' : 'down' ?>-fill ms-1 small text-primary"></i>
                                    <?php endif; ?>
                                </a>
                            </th>
                            <th>Cliente</th>
                            <th class="col-recursos">Recursos utilizados</th>
                            <th class="col-mini text-center" title="Performance de Realização (Ativos)">Taxa Histórica</th>
                            <th class="col-mini text-center" title="Score Geral de Treinamento Efetivo">Score Geral</th>
                            <th class="col-mini text-center">Link Chamados</th>
                            <th class="col-mini">Serv.</th>
                            <th>Contato</th>
                            <th>Tema</th>
                            <th>Vendedor</th>
                            <th class="text-end pe-3 col-mini">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total_resultados > 0): ?>
                            <?php
                            // Obter data/hora atual
                            $data_atual = new DateTime();
                            $timestamp_atual = $data_atual->getTimestamp();

                            foreach ($treinamentos as $t):
                                $link_google_agenda = trim((string) ($t['google_agenda_link'] ?? ''));
                                $link_google_agenda_exibicao = $link_google_agenda !== '' ? $link_google_agenda : trim((string) ($t['google_event_link'] ?? ''));
                                $cliente_exibicao = formatarNomeClienteExibicao($t['cliente_nome'] ?? '', $t['cliente_status'] ?? null, $t['cliente_data_fim'] ?? null);
                                $nf = $t['emitir_nf'] ?? '';
                                $boleto = $t['emitir_boleto'] ?? '';
                                $tef = $t['usar_tef'] ?? '';
                                $temConfiguracaoFat = $nf === 'Sim' || $boleto === 'Sim' || $tef === 'Sim';
                                $infosFatCompletas = in_array($nf, ['Sim', 'Não'], true) && in_array($boleto, ['Sim', 'Não'], true) && in_array($tef, ['Sim', 'Não'], true);
                                $faturamentoTreinamentoOk = $temConfiguracaoFat && $infosFatCompletas
                                    && ($nf !== 'Sim' || ($t['configurado'] ?? '') === 'Sim')
                                    && ($nf !== 'Sim' || !empty($t['tipo_nf']))
                                    && ($boleto !== 'Sim' || ($t['boleto_configurado'] ?? '') === 'Sim')
                                    && ($tef !== 'Sim' || ($t['tef_configurado'] ?? '') === 'Sim');
                                $faturamentoSemEmissaoTreinamento = !$temConfiguracaoFat && $infosFatCompletas;
                                // LÓGICA CORRIGIDA PARA VERIFICAR VENCIMENTO
                                $isVencido = false;

                                if ($t['status'] == 'PENDENTE' && !empty($t['data_treinamento'])) {
                                    $data_treinamento = new DateTime($t['data_treinamento']);
                                    $timestamp_treinamento = $data_treinamento->getTimestamp();

                                    // Verifica se a data/hora do treinamento já passou
                                    if ($timestamp_treinamento < $timestamp_atual) {
                                        $isVencido = true;
                                    }
                                }
                                ?>
                                <?php
                                $data_t = $t['data_treinamento'] ? strtotime($t['data_treinamento']) : 0;
                                $e_hoje = date('Y-m-d', $data_t) === date('Y-m-d');
                                $bg_class = $e_hoje ? 'bg-primary bg-opacity-10' : '';

                                $contato_banco = (!empty($t['contato_nome']) && $t['contato_nome'] !== '---') ? $t['contato_nome'] : null;
                                $contato_livre = (!empty($t['nome_contato'])) ? $t['nome_contato'] : null;

                                $contato_exibicao = $contato_banco ?: ($contato_livre ?: '---');

                                if (!empty($t['contato_telefone'])) {
                                    $contato_exibicao .= " - " . $t['contato_telefone'];
                                }
                                $autonomia_media_cliente = $autonomia_clientes[(int) $t['id_cliente']] ?? 0;
                                $classe_autonomia_completa = $autonomia_media_cliente >= 100 ? ' treinamento-autonomia-completa' : '';
                                $scoreGeral = calcularScoreGeralCliente($pdo, $t['id_cliente']);
                                $scoreNum = (int) $scoreGeral;
                                $classe_score_alto = $scoreGeral !== 'N/A' && $scoreNum >= 80 ? ' treinamento-score-alto' : '';
                                ?>
                                <tr class="<?= $bg_class . $classe_autonomia_completa . $classe_score_alto ?>">
                                    <td class="ps-4">
                                        <div class="text-dark fw-bold" style="font-size: 0.85rem; line-height: 1.1;">
                                            <?= $data_t ? date('d/m/Y', $data_t) : '---' ?>
                                        </div>
                                        <div class="d-flex align-items-center gap-1 mt-1">
                                            <span class="text-dark small fw-bold"
                                                style="font-size: 0.75rem;"><?= $data_t ? date('H:i', $data_t) : '' ?></span>
                                            <?php if ($e_hoje): ?>
                                                <span class="badge bg-primary text-white"
                                                    style="font-size: 0.55rem; padding: 1.5px 3.5px; line-height: 1;">HOJE</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-1"><span class="billing-status <?= $faturamentoTreinamentoOk ? 'billing-status-ok' : ($faturamentoSemEmissaoTreinamento ? 'billing-status-neutro' : 'billing-status-pendente') ?>"><i class="bi <?= $faturamentoTreinamentoOk ? 'bi-check-circle-fill' : ($faturamentoSemEmissaoTreinamento ? 'bi-dash-circle' : 'bi-exclamation-circle-fill') ?>"></i><?= $faturamentoTreinamentoOk ? 'Tudo configurado' : ($faturamentoSemEmissaoTreinamento ? 'Não emite' : 'Pendente') ?></span></div>
                                    </td>
                                    <td class="fw-bold">
                                        <?php
                                        $numLics = (int) ($t['num_licencas'] ?? 0);
                                        $badgeClass = '';
                                        if ($numLics == 1) {
                                            $badgeClass = 'badge-license-1';
                                        } elseif ($numLics == 2) {
                                            $badgeClass = 'badge-license-2';
                                        } elseif ($numLics >= 3) {
                                            $badgeClass = 'badge-license-3';
                                        }
                                        ?>
                                        <div class="d-flex align-items-center gap-2">
                                            <span
                                                style="color: var(--text-main);"><?= htmlspecialchars($cliente_exibicao) ?></span>
                                            <?php if ($numLics > 0): ?>
                                                <span class="badge-license <?= $badgeClass ?>" title="<?= $numLics ?> licença(s)">
                                                    <?= $numLics ?> <i class="bi bi-pc-display"></i>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="col-recursos">
                                        <div class="small fw-bold" title="Recursos utilizados pelo cliente">
                                            <?= htmlspecialchars($t['recursos'] ?: '---') ?>
                                        </div>
                                    </td>
                                    <td class="text-center align-middle">
                                        <?php
                                            $id_cliente_atual = $t['id_cliente'];
                                            $taxa = isset($taxas_clientes[$id_cliente_atual]) ? $taxas_clientes[$id_cliente_atual] : 0;
                                            $bar_color = 'bg-success';
                                            if ($taxa < 50) $bar_color = 'bg-danger';
                                            elseif ($taxa < 80) $bar_color = 'bg-warning';
                                        ?>
                                        <div class="d-flex align-items-center justify-content-center gap-2" title="Taxa Histórica: <?= $taxa ?>%">
                                            <div class="progress" style="width: 50px; height: 8px; border-radius: 4px; background: rgba(0,0,0,0.05); border: 1px solid rgba(0,0,0,0.1);">
                                                <div class="progress-bar <?= $bar_color ?>" style="width: <?= $taxa ?>%; border-radius: 4px;"></div>
                                            </div>
                                            <span class="small fw-bold text-muted"><?= $taxa ?>%</span>
                                        </div>
                                    </td>

                                    <td class="text-center align-middle">
                                        <?php
                                            $scoreColor = 'text-success';
                                            if ($scoreGeral === 'N/A') $scoreColor = 'text-muted';
                                            elseif ($scoreNum < 45) $scoreColor = 'text-danger';
                                            elseif ($scoreNum < 80) $scoreColor = 'text-warning';
                                        ?>
                                        <div class="fw-bold score-geral <?= $scoreColor ?>"><?= htmlspecialchars($scoreGeral) ?></div>
                                    </td>

                                    <td class="text-center col-mini">
                                        <?php
                                        $link_chamados_tr = !empty($t['id_cliente_api'])
                                            ? 'https://interno.gestaopro.srv.br/?cliente=' . rawurlencode((string)$t['id_cliente_api']) . '&aba=chamados'
                                            : '';
                                        ?>
                                        <?php if (!empty($link_chamados_tr)): ?>
                                            <a href="<?= htmlspecialchars($link_chamados_tr) ?>" target="_blank"
                                               class="btn btn-sm btn-outline-success fw-bold"
                                               title="Abrir Link Chamados"
                                               style="font-size: 0.75rem; white-space: nowrap;">
                                                <i class="bi bi-headset me-1"></i> Chamados
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">---</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="fw-bold">
                                        <div class="small"><?= htmlspecialchars($t['servidor'] ?: '---') ?></div>
                                    </td>
                                    <td>
                                        <div class="small fw-bold"><?= htmlspecialchars($contato_exibicao) ?></div>
                                    </td>
                                    <td>
                                        <div class="small fw-bold"><?= htmlspecialchars($t['tema']) ?></div>
                                    </td>
                                    <td>
                                        <div class="small text-uppercase fw-bold"><?= htmlspecialchars($t['vendedor'] ?? '---') ?>
                                        </div>
                                    </td>

                                    <td class="text-end pe-3 col-mini">
                                        <?php $id_tr = (int) $t['id_treinamento']; ?>
                                        <div class="d-flex justify-content-end gap-1 flex-nowrap">
                                            <?php
                                            $id_agenda_api = (int) ($t['gestaopro_agenda_id'] ?? 0);
                                            $link_treinamento_gestaopro = $id_agenda_api > 0
                                                ? 'https://interno.gestaopro.srv.br/?eventoId=' . rawurlencode((string) $id_agenda_api)
                                                : '';
                                            ?>
                                            <?php if ($link_treinamento_gestaopro !== ''): ?>
                                                <a href="<?= htmlspecialchars($link_treinamento_gestaopro, ENT_QUOTES, 'UTF-8') ?>"
                                                   target="_blank" rel="noopener noreferrer"
                                                   class="btn btn-sm btn-outline-primary"
                                                   data-bs-toggle="tooltip" data-bs-title="Abrir treinamento no GestãoPRO"
                                                   aria-label="Abrir treinamento no GestãoPRO">
                                                    <i class="bi bi-box-arrow-up-right"></i> API
                                                </a>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-outline-success"
                                                onclick="abrirModalFaturamentoTreinamento(this)"
                                                data-bs-toggle="tooltip" data-bs-title="Configurar Faturamento"
                                                data-id="<?= (int) $t['id_cliente'] ?>"
                                                data-nf="<?= htmlspecialchars($t['emitir_nf'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-nf-configurado="<?= htmlspecialchars($t['configurado'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-tipo-nf="<?= htmlspecialchars($t['tipo_nf'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-tef="<?= htmlspecialchars($t['usar_tef'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-tef-configurado="<?= htmlspecialchars($t['tef_configurado'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-boleto="<?= htmlspecialchars($t['emitir_boleto'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-boleto-configurado="<?= htmlspecialchars($t['boleto_configurado'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                data-cliente="<?= htmlspecialchars($t['cliente_nome'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                aria-label="Configurar Faturamento">
                                                <i class="bi bi-receipt"></i>
                                            </button>
                                            <!-- 1. HISTÓRICO (CRM) -->
                                            <button class="btn btn-sm btn-outline-primary btn-history-client"
                                                data-bs-toggle="tooltip" data-bs-title="Ver Histórico/CRM"
                                                data-id="<?= $t['id_cliente'] ?>"
                                                data-nome="<?= htmlspecialchars($cliente_exibicao) ?>"
                                                title="Ver Histórico/CRM">
                                                <i class="bi bi-journal-text"></i> CRM
                                            </button>

                                            <button class="btn btn-sm btn-outline-info btn-open-effective"
                                                data-bs-toggle="tooltip" data-bs-title="Abrir avaliação efetiva"
                                                data-id-cliente="<?= (int) $t['id_cliente'] ?>"
                                                title="Avaliação efetiva">
                                                <i class="bi bi-clipboard-check"></i>
                                            </button>

                                            <?php
                                            $nome_contato_wp = trim((string) ($t['contato_nome'] ?? ''));
                                            if ($nome_contato_wp === '') {
                                                $nomeLivre = trim((string) ($t['nome_contato'] ?? ''));
                                                $nomeCliente = trim((string) ($t['cliente_nome'] ?? ''));
                                                if ($nomeLivre !== '' && mb_strtolower($nomeLivre, 'UTF-8') !== mb_strtolower($nomeCliente, 'UTF-8')) {
                                                    $nome_contato_wp = $nomeLivre;
                                                }
                                            }
                                            $saudacao_wp = $nome_contato_wp !== '' ? "Olá, {$nome_contato_wp}!" : 'Olá!';
                                            $dt_treino = new DateTime($t['data_treinamento'], new DateTimeZone('America/Sao_Paulo'));
                                            $dias_semana_wp = ['1' => 'Segunda-Feira', '2' => 'Terça-Feira', '3' => 'Quarta-Feira', '4' => 'Quinta-Feira', '5' => 'Sexta-Feira', '6' => 'Sábado', '7' => 'Domingo'];
                                            $data_f = $dt_treino->format('d/m') . ' ' . ($dias_semana_wp[$dt_treino->format('N')] ?? '');
                                            $dt_treino_fim = clone $dt_treino;
                                            $dt_treino_fim->modify('+1 hour');
                                            $hora_inicio = $dt_treino->format('H:i');
                                            $hora_fim = $dt_treino_fim->format('H:i');
                                            $tema_f = mb_strtoupper(trim((string) ($t['tema'] ?? '')));
                                            $link_google_meet = trim((string) ($t['google_event_link'] ?? ''));
                                            $link_google_agenda = trim((string) ($t['google_agenda_link'] ?? ''));

                                            $msg_wp = "{$saudacao_wp} 👋\n\n✅ Seu treinamento GestãoPRO está confirmado!\n\n";
                                            $msg_wp .= "🔢 ID do treinamento: #{$t['id_treinamento']}\n";
                                            $msg_wp .= "📅 *Data:* {$data_f}\n";
                                            $msg_wp .= "🕒 *Horário do treinamento:* das {$hora_inicio}h às {$hora_fim}h, horário de Brasília.\n";
                                            $msg_wp .= "🎯 *Tema:* {$tema_f}\n";
                                            $msg_wp .= "\n💻 *Acesse pelo Google Meet:*\n" . ($link_google_meet ?: 'não informado') . "\n";
                                            if ($link_google_agenda !== '') {
                                                $msg_wp .= "\n📆 *Adicione à sua agenda:*\n" . $link_google_agenda . "\n";
                                            }
                                            $msg_wp .= "\n📌 *Lembrete importante:* no momento do treinamento, tenha o *TeamViewer* ou *AnyDesk* instalado e pronto para uso.\n\nQualquer dúvida, é só me chamar. Até lá! 🚀";
                                            $msg_wp_attr = htmlspecialchars($msg_wp, ENT_QUOTES, 'UTF-8');
                                            ?>
                                            <?php if (!empty($link_google_meet)): ?>
                                                <a href="<?= htmlspecialchars($link_google_meet) ?>" target="_blank" class="btn btn-sm btn-success" data-bs-toggle="tooltip" data-bs-title="Google Meet">
                                                    <i class="bi bi-camera-video"></i> Meet
                                                </a>
                                            <?php endif; ?>

                                            <button class="btn btn-sm btn-outline-success copy-whatsapp-message"
                                                data-bs-toggle="tooltip" data-bs-title="Copiar WhatsApp"
                                                data-message="<?= $msg_wp_attr ?>">
                                                <i class="bi bi-whatsapp"></i>
                                            </button>

                                            <!-- 3. FINALIZAR -->
                                            <?php if (strtoupper($t['status']) == 'PENDENTE'): ?>
                                                <button class="btn btn-sm btn-outline-success open-finish-modal" data-id="<?= $id_tr ?>"
                                                    data-id-cliente="<?= (int) $t['id_cliente'] ?>"
                                                    data-cliente="<?= htmlspecialchars($cliente_exibicao) ?>"
                                                    data-tema="<?= htmlspecialchars($t['tema']) ?>"
                                                    data-api-link="<?= htmlspecialchars($link_treinamento_gestaopro, ENT_QUOTES, 'UTF-8') ?>"
                                                    title="Finalizar"
                                                    data-bs-toggle="tooltip">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                            <?php endif; ?>

                                            <!-- 3a. REATIVAR (só para treinamentos finalizados/encerrados) -->
                                            <?php
                                                $status_atual = strtoupper(trim((string) ($t['status'] ?? '')));
                                                $status_reativavel = in_array($status_atual, ['RESOLVIDO', 'FINALIZADO', 'ENCERRADO', 'ENCERRADA'], true);
                                            ?>
                                            <?php if ($status_reativavel): ?>
                                                <a href="?reativar_treinamento=<?= $id_tr ?>&mostrar_todos=1"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    data-bs-toggle="tooltip"
                                                    data-bs-title="Reativar treinamento"
                                                    onclick="return confirm('Deseja realmente reativar este treinamento?')">
                                                    <i class="bi bi-arrow-repeat"></i> ↻ Reativar
                                                </a>
                                            <?php endif; ?>

                                            <!-- 3b. ENVIAR PARA PENDÊNCIAS (só para resolvidos) -->
                                            <?php if (strtoupper($t['status']) == 'RESOLVIDO'): ?>
                                                <a href="?enviar_pendencia=<?= $id_tr ?>&mostrar_todos=1"
                                                    class="btn btn-sm btn-outline-warning"
                                                    data-bs-toggle="tooltip"
                                                    data-bs-title="Enviar para Pendências"
                                                    onclick="return confirm('Deseja enviar o treinamento #<?= $id_tr ?> para a lista de pendências?')">
                                                    <i class="bi bi-exclamation-circle"></i>
                                                </a>
                                            <?php endif; ?>

                                            <!-- 4. EXCLUIR -->
                                            <a href="?delete=<?= $id_tr ?>&pagina=<?= $pagina ?>&filtro_cliente=<?= urlencode($filtro_cliente) ?>"
                                                class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip"
                                                data-bs-title="Excluir" onclick="return confirm('Excluir este treinamento?')">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" class="text-center py-5">
                                    <div class="mb-3">
                                        <i class="bi bi-calendar-x text-muted" style="font-size: 3rem;"></i>
                                    </div>
                                    <h5 class="text-muted mb-2">Nenhum treinamento encontrado</h5>
                                    <p class="text-muted mb-4">
                                        <?php if (!empty($filtro_cliente)): ?>
                                            Não foram encontrados treinamentos para o cliente
                                            "<?= htmlspecialchars($filtro_cliente) ?>"
                                        <?php else: ?>
                                            Você ainda não possui treinamentos cadastrados.
                                        <?php endif; ?>
                                    </p>
                                    <button class="btn btn-primary d-flex align-items-center mx-auto" data-bs-toggle="modal"
                                        data-bs-target="#modalTreinamento">
                                        <i class="bi bi-plus-lg me-2"></i>Criar Primeiro Treinamento
                                    </button>
                                    <?php if (!empty($filtro_cliente)): ?>
                                        <a href="treinamentos.php" class="btn btn-outline-secondary ms-2 d-flex align-items-center">
                                            <i class="bi bi-x-lg me-1"></i>Limpar Filtro
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Paginação -->
            <?php if ($total_paginas > 1): ?>
                <div class="p-4 border-top">
                    <nav aria-label="Navegação de páginas">
                        <ul class="pagination justify-content-center mb-0 gap-1">
                            <?php if ($pagina > 1): ?>
                                <li class="page-item">
                                    <a class="page-link rounded-3 border-0 bg-light"
                                        href="treinamentos.php?pagina=<?= $pagina - 1 ?>&ordenacao=<?= $ordenacao ?>&direcao=<?= $direcao ?>&filtro_cliente=<?= urlencode($filtro_cliente) ?><?= $mostrar_todos ? '&mostrar_todos=1' : '' ?>">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                </li>
                            <?php endif; ?>

                            <?php
                            $inicio = max(1, $pagina - 2);
                            $fim = min($total_paginas, $pagina + 2);

                            for ($i = $inicio; $i <= $fim; $i++):
                                ?>
                                <li class="page-item <?= ($i == $pagina) ? 'active' : '' ?>">
                                    <a class="page-link rounded-3 border-0 <?= ($i == $pagina) ? 'bg-primary text-white' : 'bg-light text-muted' ?>"
                                        href="treinamentos.php?pagina=<?= $i ?>&ordenacao=<?= $ordenacao ?>&direcao=<?= $direcao ?>&filtro_cliente=<?= urlencode($filtro_cliente) ?><?= $mostrar_todos ? '&mostrar_todos=1' : '' ?>">
                                        <?= $i ?>
                                    </a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($pagina < $total_paginas): ?>
                                <li class="page-item">
                                    <a class="page-link rounded-3 border-0 bg-light"
                                        href="treinamentos.php?pagina=<?= $pagina + 1 ?>&ordenacao=<?= $ordenacao ?>&direcao=<?= $direcao ?>&filtro_cliente=<?= urlencode($filtro_cliente) ?><?= $mostrar_todos ? '&mostrar_todos=1' : '' ?>">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?> <!-- /Fim VIEW LIST -->

    <?php if ($view_mode === 'calendar'): ?>
        <div class="dashboard-section gsap-reveal">
            <div id="calendar-container"
                style="background: var(--bg-card); padding: 1rem; border-radius: var(--radius-lg); border: 1px solid var(--border-color); overflow: hidden;">
                <div id="calendar"></div>
            </div>
        </div>
        <style>
            /* Container e Estrutura Base */
            .fc-theme-standard {
                background: var(--bg-card);
                border-radius: 16px;
                /* Borda bem arredondada para todo o calendário */
                border: 1px solid var(--border-color);
                overflow: hidden;
                box-shadow: var(--shadow-sm);
            }

            .fc-theme-standard td,
            .fc-theme-standard th {
                border-color: var(--border-color);
            }

            /* Toolbar e Botões */
            .fc-toolbar {
                padding: 1rem;
                margin-bottom: 0 !important;
                border-bottom: 1px solid var(--border-color);
                background: var(--bg-body);
            }

            .fc-toolbar-title {
                color: var(--text-main);
                font-family: var(--font-heading);
                font-weight: 800;
                font-size: 1.4rem !important;
                letter-spacing: -0.02em;
            }

            .fc .fc-button-primary {
                background-color: var(--bg-card);
                border: 1px solid var(--border-color);
                color: var(--text-main);
                font-weight: 600;
                border-radius: 8px;
                /* Arredondamento suave nos botões */
                text-transform: capitalize;
                padding: 0.4rem 1rem;
                box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
                transition: all 0.2s ease;
            }

            .fc .fc-button-primary:hover {
                background-color: var(--primary-light);
                border-color: var(--primary);
                color: var(--primary);
            }

            .fc .fc-button-primary:not(:disabled).fc-button-active,
            .fc .fc-button-primary:not(:disabled):active {
                background-color: var(--primary);
                border-color: var(--primary);
                color: white;
                box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
            }

            /* Cabeçalho dos Dias (Dom, Seg, Ter...) */
            .fc-col-header-cell {
                background: var(--bg-body);
                padding: 12px 0;
            }

            .fc-theme-standard .fc-scrollgrid {
                border: none;
            }

            .fc-col-header-cell-cushion {
                color: var(--text-muted);
                text-transform: uppercase;
                font-size: 0.75rem;
                font-weight: 700;
                letter-spacing: 0.05em;
                text-decoration: none;
            }

            .fc-col-header-cell-cushion:hover {
                color: var(--text-main);
                text-decoration: none;
            }

            /* Eventos - Design Técnico e Preciso */
            .fc-event {
                border: none;
                border-radius: 2px !important;
                padding: 0 !important;
                font-size: 0.75rem;
                font-family: var(--font-body);
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                cursor: pointer;
                transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
                margin: 2px;
                border-left: 4px solid rgba(255, 255, 255, 0.3) !important;
                overflow: visible !important;
            }

            /* Min-height apenas para timeGrid (Semana/Dia) */
            .fc-timegrid-event .fc-event-main {
                min-height: 60px;
            }

            /* View Mensal: eventos compactos e horizontais */
            .fc-daygrid-event {
                min-height: auto !important;
                border-radius: 4px !important;
                margin: 1px 2px !important;
            }

            .fc-daygrid-event .fc-event-main {
                padding: 2px 6px !important;
            }

            .fc-daygrid-dot-event {
                padding: 2px 4px !important;
            }

            .fc-v-event {
                border: none !important;
            }

            .fc-timegrid-event {
                margin-bottom: 2px !important;
            }

            .fc-event:hover {
                transform: scale(1.02);
                filter: brightness(1.15);
                box-shadow: 0 8px 24px rgba(0, 0, 0, 0.3);
                z-index: 10;
            }

            .fc-event-time {
                font-weight: 800;
                background: rgba(0, 0, 0, 0.1);
                padding: 1px 4px;
                border-radius: 0 0 4px 0;
                font-size: 0.65rem;
            }

            .fc-event-title {
                font-weight: 700;
            }

            /* Células de Dias Gerais */
            .fc-daygrid-day-number {
                color: var(--text-main);
                font-weight: 600;
                font-size: 0.85rem;
                padding: 8px 12px;
                text-decoration: none;
                opacity: 0.7;
                transition: opacity 0.2s ease;
            }

            .fc-daygrid-day-number:hover {
                opacity: 1;
                text-decoration: none;
            }

            .fc-day-today {
                background-color: rgba(67, 97, 238, 0.05) !important;
            }

            /* TimeGrid (Semana/Dia) Específico */
            .fc-timegrid-slot-label-cushion {
                color: var(--text-muted);
                font-size: 0.75rem;
                font-weight: 600;
            }

            .fc-timegrid-slot {
                height: 2.0rem !important;
                /* Aumenta a altura de cada slot de tempo para evitar sobreposição */
            }

            .fc-timegrid-axis-cushion {
                color: var(--text-muted);
                font-size: 0.75rem;
            }

            /* Mais/Popover */
            .fc-daygrid-more-link {
                color: var(--primary);
                font-weight: 700;
                font-size: 0.75rem;
                padding: 2px 4px;
                border-radius: 4px;
            }

            .fc-daygrid-more-link:hover {
                background: var(--primary-light);
                text-decoration: none;
            }

            .fc .fc-popover {
                background: var(--bg-card);
                border: 1px solid var(--border-color);
                border-radius: 12px;
                box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
                overflow: hidden;
            }

            .fc .fc-popover-header {
                background: var(--bg-body);
                padding: 10px 15px;
            }

            .fc .fc-popover-title {
                color: var(--text-main);
                font-weight: 700;
                font-size: 0.9rem;
                letter-spacing: -0.01em;
            }

            .fc .fc-popover-close {
                color: var(--text-muted);
                opacity: 0.7;
            }

            /* Ajuste do dia de Hoje (Header e Corpo) */
            th.fc-col-header-cell.fc-day-today {
                background-color: var(--primary) !important;
            }

            th.fc-col-header-cell.fc-day-today .fc-col-header-cell-cushion {
                color: #ffffff !important;
            }

            /* Ajuste do Eixo de Tempo e Canto Superior Esquerdo Branco */
            .fc-theme-standard .fc-timegrid-axis {
                background: var(--bg-body) !important;
            }

            th.fc-timegrid-axis {
                background-color: var(--bg-body) !important;
            }

            .fc-timegrid-axis-cushion,
            .fc-timegrid-slot-label-cushion {
                color: var(--text-muted) !important;
                font-size: 0.75rem;
                font-weight: 600;
            }
        </style>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var calendarEl = document.getElementById('calendar');
                if (calendarEl) {
                    var calendar = new FullCalendar.Calendar(calendarEl, {
                        initialView: 'timeGridWeek',
                        locale: 'pt-br',
                        headerToolbar: {
                            left: 'prev,next today',
                            center: 'title',
                            right: 'dayGridMonth,timeGridWeek,timeGridDay'
                        },
                        events: 'treinamentos.php?api_calendario=1&filtro_cliente=<?= urlencode($filtro_cliente) ?>',
                        buttonText: {
                            today: 'Hoje',
                            month: 'Mês',
                            week: 'Semana',
                            day: 'Dia'
                        },
                        height: 'auto',
                        expandRows: true, // Garante que as linhas ocupem o espaço disponível
                        dayMaxEvents: true,
                        allDaySlot: false,
                        slotMinTime: '08:00:00',
                        slotMaxTime: '17:30:00',
                        hiddenDays: [0, 6],
                        displayEventTime: false,
                        eventContent: function (arg) {
                            let client = arg.event.extendedProps.cliente || '';
                            let contact = arg.event.extendedProps.contato || '';
                            let phone = arg.event.extendedProps.telefone || '';
                            let viewType = arg.view.type;

                            // Formatação manual do horário (ex: 08:30)
                            let startTime = "";
                            if (arg.event.start) {
                                let h = arg.event.start.getHours().toString().padStart(2, '0');
                                let m = arg.event.start.getMinutes().toString().padStart(2, '0');
                                startTime = h + ":" + m;
                            }

                            let html = '';

                            // Layout COMPACTO para view Mensal (dayGridMonth)
                            if (viewType === 'dayGridMonth') {
                                html = `
                                <div style="padding: 2px 4px; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; background-color: var(--primary); border-radius: 3px;">
                                    <span class="fw-bold" style="font-size: 0.65rem; color: #fff;">${startTime}</span>
                                    <span class="fw-bold" style="font-size: 0.7rem; color: #fff; margin-left: 4px;">${client.toUpperCase()}</span>
                                </div>
                            `;
                            } else {
                                // Layout DETALHADO para Semana/Dia (timeGridWeek / timeGridDay)
                                html = `
                                <div class="fc-event-main-frame d-flex flex-column" style="padding: 4px 6px; line-height: 1.2; height: 100%; border-radius: 2px;">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <div class="fw-900" style="font-size: 0.7rem; color: #fff;">${startTime}</div>
                                        ${phone ? `<div style="font-size: 0.65rem; color: #fff; background: rgba(0,0,0,0.3); padding: 1px 5px; border-radius: 10px; font-weight: 700;"><i class="bi bi-telephone"></i> ${phone}</div>` : ''}
                                    </div>
                                    <div class="fc-event-title-container">
                                        <div class="fw-800 text-truncate" style="font-size: 0.75rem; color: #fff; margin-bottom: 2px;">${client.toUpperCase()}</div>
                                        <div class="d-flex align-items-center gap-1" style="font-size: 0.65rem; color: rgba(255,255,255,0.9); white-space: nowrap; overflow: hidden;">
                                            <i class="bi bi-person-fill"></i> ${contact}
                                        </div>
                                    </div>
                                </div>
                            `;
                            }
                            return { html: html };
                        },
                        eventClick: function (info) {
                            try {
                                if (info.event.extendedProps && info.event.extendedProps.cliente) {
                                    window.location.href = 'treinamentos.php?view=list&filtro_cliente=' + encodeURIComponent(info.event.extendedProps.cliente);
                                }
                            } catch (e) { }
                        }
                    });
                    calendar.render();
                }
            });
        </script>
    <?php endif; ?>

</div>

<!-- TOAST PARA CONFIRMAÇÃO DE CÓPIA -->
<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="copyToast" class="toast toast-success border-0" role="alert">
        <div class="toast-header bg-success text-white border-0">
            <i class="bi bi-check-circle-fill me-2"></i>
            <strong class="me-auto">Sucesso!</strong>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast"></button>
        </div>
        <div class="toast-body bg-white text-dark">
            <span id="toastMessage">Link copiado para a área de transferência!</span>
        </div>
    </div>
</div>

<!-- MODAL PARA VER OBSERVAÇÕES -->
<div class="modal fade" id="modalViewObs" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 px-4 pt-4">
                <h5 class="fw-bold text-dark"><i class="bi bi-chat-left-text me-2 text-info"></i>Observações do
                    Treinamento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 pb-4">
                <div class="mb-3">
                    <div class="small text-muted mb-2 text-uppercase fw-bold">
                        <i class="bi bi-building me-1"></i>Cliente:
                        <span id="view_obs_cliente" class="text-primary"></span>
                    </div>
                </div>
                <div class="p-3 bg-light rounded-3 border">
                    <h6 class="fw-bold text-muted mb-2">Observações da Finalização:</h6>
                    <div id="view_obs_text" class="mb-0 text-dark" style="white-space: pre-wrap; line-height: 1.6;">
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Agendar/Editar Treinamento -->
<div class="modal fade" id="modalTreinamento" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" class="modal-content border-0 shadow-lg" id="formAgendaTreinamento"
            style="border-radius: 15px;">
            <div class="modal-header border-0 px-4 pt-4">
                <h5 class="fw-bold" id="modalTitle">Agendar Treinamento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4">
                <input type="hidden" name="id_treinamento" id="id_treinamento">
                <input type="hidden" name="status" id="status" value="PENDENTE">

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-bold text-muted mb-0">Cliente</label>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="mostrar_encerrados_modal" style="cursor: pointer;">
                            <label class="form-check-label small text-muted" for="mostrar_encerrados_modal" style="cursor: pointer; font-size: 0.7rem;">Mostrar Encerrados</label>
                        </div>
                    </div>
                    <select name="id_cliente" id="id_cliente" class="form-select" required
                        onchange="filterContatos(this.value); atualizarRecursosCliente(this.value)">
                        <option value="">Selecione o cliente...</option>
                        <?php
                        foreach ($clientes_list as $c): 
                            $is_ativo = (empty($c['data_fim']) || $c['data_fim'] === '0000-00-00' || strtotime($c['data_fim']) > time());
                        ?>
                            <option value="<?= $c['id_cliente'] ?>" data-ativo="<?= $is_ativo ? '1' : '0' ?>" data-recursos="<?= htmlspecialchars($c['recursos'] ?? '', ENT_QUOTES) ?>" <?= !$is_ativo ? 'style="display:none;"' : '' ?>>
                                <?= htmlspecialchars($c['fantasia']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Contato</label>
                    <select name="id_contato" id="id_contato" class="form-select" required disabled>
                        <option value="">Aguardando cliente...</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Recursos utilizados pelo cliente</label>
                    <div id="recursos_cliente" class="form-control bg-light text-muted" style="min-height: 38px;">Selecione um cliente para consultar.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Tema</label>
                    <select name="tema" id="tema" class="form-select" required>
                        <option value="INSTALAÇÃO SISTEMA">INSTALAÇÃO SISTEMA</option>
                        <option value="CONFIGURAR GESTAOGPT">CONFIGURAR GESTAOGPT</option>
                        <option value="CONFIGURAR ASSISTÊNCIAPRO">CONFIGURAR ASSISTÊNCIAPRO</option>
                        <option value="CADASTROS/ESTOQUE">CADASTROS/ESTOQUE</option>
                        <option value="CUSTOMIZAÇÕES">CUSTOMIZAÇÕES</option>
                        <option value="VENDAS">VENDAS</option>
                        <option value="COMPRAS">COMPRAS</option>
                        <option value="FATURAMENTO/NF">FATURAMENTO/NF</option>
                        <option value="FINANCEIRO/CAIXA">FINANCEIRO/BOLETOS/CAIXA</option>
                        <option value="PRODUÇÃO/OS">PRODUÇÃO/OS</option>
                        <option value="RELATÓRIOS">RELATÓRIOS</option>
                        <option value="ATENDIMENTOS">ATENDIMENTOS</option>
                        <option value="DUVIDAS">DUVIDAS</option>
                    </select>
                </div>

                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label small fw-bold text-muted">Data/Hora</label>
                        <input type="datetime-local" name="data_treinamento" id="data_treinamento" class="form-control">
                    </div>
                </div>

                <div class="mt-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <label class="form-label small fw-bold text-muted mb-0">Horários disponíveis (próximos 5 dias)</label>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                id="btn_buscar_disponibilidade">
                                <i class="bi bi-calendar-week me-1"></i>Atualizar
                            </button>
                        </div>
                    </div>
                    <div id="disponibilidade_resultado" class="border rounded-3 p-2 bg-light small text-muted">
                        Clique em "Atualizar" para listar os horarios livres.
                    </div>
                </div>

            </div>
            <div class="modal-footer border-0 p-4">
                <button type="button" class="btn btn-light px-4 fw-bold" data-bs-dismiss="modal">Fechar</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">Salvar Alterações</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Finalizar Treinamento -->
<div class="modal fade" id="modalEncerrar" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 px-4 pt-4">
                <h5 class="fw-bold text-dark"><i class="bi bi-journal-check me-2 text-success"></i>Finalizar Treinamento
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 text-start">
                <input type="hidden" name="id_treinamento" id="modal_id_treinamento">
                <input type="hidden" name="confirmar_encerramento" value="1">

                <div class="mb-3 p-3 bg-light rounded-3 border">
                    <div class="small text-muted mb-1 text-uppercase fw-bold" style="font-size: 0.65rem;">Informações:
                    </div>
                    <div class="fw-bold text-primary" id="modal_cliente_info"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase d-block mb-2">O treinamento foi
                        realizado?</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <input class="btn-check pendencia-opcao" type="radio" name="treinamento_realizado"
                                id="treinamento_realizado_sim" value="sim" required checked>
                            <label
                                class="btn btn-outline-success w-100 p-3 h-100 d-flex flex-column align-items-center justify-content-center"
                                for="treinamento_realizado_sim">
                                <i class="bi bi-check-circle fs-4 mb-1"></i>
                                <span class="fw-bold" style="font-size: 0.8rem;">Sim, realizado</span>
                            </label>
                        </div>
                        <div class="col-6">
                            <input class="btn-check pendencia-opcao" type="radio" name="treinamento_realizado"
                                id="treinamento_realizado_nao" value="nao" required>
                            <label
                                class="btn btn-outline-danger w-100 p-3 h-100 d-flex flex-column align-items-center justify-content-center"
                                for="treinamento_realizado_nao">
                                <i class="bi bi-x-circle fs-4 mb-1"></i>
                                <span class="fw-bold" style="font-size: 0.8rem;">Não realizado</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">O que ficou acordado com o
                        cliente?</label>
                    <textarea name="observacoes" class="form-control" rows="4"
                        placeholder="Descreva os detalhes da sessão..." required></textarea>
                </div>
                <div class="mb-3 p-3 rounded-3 border bg-light">
                    <label class="form-label small fw-bold text-muted text-uppercase d-block mb-2">O cliente solicitou material passo a passo?</label>
                    <div class="d-flex flex-wrap gap-3">
                        <div class="form-check">
                            <input class="form-check-input material-opcao" type="radio" name="solicitou_material" id="solicitou_material_sim" value="sim" required>
                            <label class="form-check-label fw-semibold" for="solicitou_material_sim">Sim, enviar vídeo/apostila</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input material-opcao" type="radio" name="solicitou_material" id="solicitou_material_nao" value="nao" required>
                            <label class="form-check-label fw-semibold" for="solicitou_material_nao">Não</label>
                        </div>
                    </div>
                    <div id="tema-material-wrap" class="mt-3 d-none">
                        <label for="tema_material" class="form-label small fw-bold text-muted text-uppercase">Tema solicitado</label>
                            <textarea name="tema_material" id="tema_material" class="form-control" rows="2" placeholder="Informe o procedimento do sistema para o vídeo ou apostila" disabled></textarea>
                        <div class="form-text">A solicitação ficará acumulada na tela de materiais até ser marcada como enviada.</div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase d-block mb-2">Pendências após o
                        fim?</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <input class="btn-check pendencia-opcao" type="radio" name="tem_pendencia"
                                id="tem_pendencia_nao" value="nao" required>
                            <label
                                class="btn btn-outline-success w-100 p-3 h-100 d-flex flex-column align-items-center justify-content-center"
                                for="tem_pendencia_nao">
                                <i class="bi bi-check-circle fs-4 mb-1"></i>
                                <span class="fw-bold" style="font-size: 0.8rem;">Sem Pendência</span>
                            </label>
                        </div>
                        <div class="col-6">
                            <input class="btn-check pendencia-opcao" type="radio" name="tem_pendencia"
                                id="tem_pendencia_sim" value="sim" required>
                            <label
                                class="btn btn-outline-warning w-100 p-3 h-100 d-flex flex-column align-items-center justify-content-center"
                                for="tem_pendencia_sim">
                                <i class="bi bi-exclamation-triangle fs-4 mb-1"></i>
                                <span class="fw-bold" style="font-size: 0.8rem;">Com Pendência</span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="form-text small opacity-75">A marcacao com/sem pendencia e obrigatoria para concluir o
                    treinamento.</div>
            </div>
            <div class="modal-footer border-0 p-4 d-flex justify-content-end align-items-center flex-wrap gap-2">
                <button type="button" id="btn-abrir-avaliacao-efetiva" class="btn btn-outline-primary px-4 fw-bold d-inline-flex align-items-center">
                    <i class="bi bi-clipboard-check me-2"></i>Avaliação efetiva
                </button>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-light px-4 fw-bold" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success px-4 fw-bold shadow-sm">Encerrar e Salvar</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Modal Gerenciar Link Manual -->
<div class="modal fade" id="modalGoogleLink" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 px-4 pt-4">
                <h5 class="fw-bold text-dark"><i class="bi bi-link-45deg me-2 text-primary"></i>Link Google Agenda</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 text-start">
                <input type="hidden" name="id_treinamento" id="google_modal_id_treinamento">
                <input type="hidden" name="salvar_link_google" value="1">

                <div class="mb-3 p-3 bg-light rounded-3 border">
                    <div class="small text-muted mb-1 text-uppercase fw-bold" style="font-size: 0.65rem;">Treinamento:
                    </div>
                    <div class="fw-bold text-primary" id="google_modal_cliente_info"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">Convite Google Agenda</label>
                    <input type="url" name="google_event_link" id="google_event_link_field" class="form-control mb-2"
                        placeholder="https://calendar.app.google/...">


                </div>
                <div class="form-text small opacity-75">
                    Cole o link de convite do Google Agenda caso a sincronização automática não seja possível.
                </div>
            </div>
            <div class="modal-footer border-0 p-4">
                <button type="button" class="btn btn-light px-4 fw-bold" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">Salvar Link</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL PARA VISUALIZAR HISTÓRICO DO CLIENTE (AJAX) -->
<div class="modal fade" id="modalHistoricoCliente" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-800 mb-0">
                    <i class="bi bi-journal-text me-2 text-primary"></i> Históricos: <span id="hist_cliente_nome"
                        class="text-primary"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div id="hist_dashboard_container" class="row g-3 mb-3"></div>
                <div id="hist_obs_container">
                    <div class="text-center py-5">
                        <div class="spinner-border" role="status" style="color: #7209b7;"></div>
                        <p class="mt-2 text-muted">Carregando históricos...</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 d-flex flex-column gap-2">
                <button type="button" id="btn-abrir-avaliacao-efetiva-crm" class="btn btn-outline-primary w-100 fw-bold">
                    <i class="bi bi-clipboard-check me-2"></i> Abrir avaliação efetiva
                </button>
                <button type="button" class="btn btn-premium w-100" onclick="abrirModalNovaObs()"
                    style="background: linear-gradient(135deg, var(--primary) 0%, #1e293b 100%); color: white; border-radius: 12px; font-weight: 700; padding: 12px;">
                    <i class="bi bi-plus-circle me-2"></i> Adicionar Novo Registro Agora
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL PARA ADICIONAR NOVA OBSERVAÇÃO (HISTÓRICO) -->
<div class="modal fade" id="modalNovaObsCliente" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 15px;">
            <input type="hidden" name="action" value="save_client_observation">
            <input type="hidden" name="id_cliente" id="nova_obs_id_cliente">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="fw-800 mb-0">Novo Registro de <span class="text-primary">Histórico</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Título do Evento</label>
                    <input type="text" name="titulo" class="form-control" placeholder="Ex: Contato via WhatsApp"
                        required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Tipo</label>
                        <select name="tipo" class="form-select">
                            <option value="INFORMAÇÃO">Informação</option>
                            <option value="CONTATO">Contato Extra</option>
                            <option value="AJUSTE">Ajuste Técnico</option>
                            <option value="PROBLEMA">Problema / Bug</option>
                            <option value="MELHORIA">Sugestão / Melhoria</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Autor</label>
                        <input type="text" name="autor" class="form-control" value="Suporte" placeholder="Seu nome">
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-bold text-muted">Conteúdo Detalhado</label>
                    <textarea name="conteudo" class="form-control" rows="5"
                        placeholder="Descreva o que foi feito ou conversado..." required></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 p-4 pt-0">
                <button type="submit" class="btn btn-premium w-100 shadow-sm"
                    style="background: linear-gradient(135deg, var(--primary) 0%, #1e293b 100%); color: white; border-radius: 12px; font-weight: 700; padding: 12px;">Salvar
                    no Histórico Permanente</button>
            </div>
        </form>
    </div>
</div>


<script>
    // Inicializar tooltips
    document.addEventListener('DOMContentLoaded', function () {
        const openGoogleAgendaLink = <?= json_encode($open_google_agenda, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
        const openGoogleAgendaTreinamentoId = <?= (int) $open_google_agenda_treinamento_id ?>;
        if (openGoogleAgendaLink) {
            const win = window.open(openGoogleAgendaLink, '_blank', 'noopener');
            if (!win) {
                alert('O navegador bloqueou a abertura em nova guia. Libere pop-ups para este site e tente novamente.');
            }
            if (openGoogleAgendaTreinamentoId > 0) {
                const redirectUrl = 'treinamentos.php?msg=Link+do+Google+Agenda+copiado.+Cole+no+campo+manual+abaixo.&tipo=info&open_google_modal_id=' + openGoogleAgendaTreinamentoId;
                setTimeout(function () {
                    window.location.href = redirectUrl;
                }, 450);
            }
        }

        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })

        // Auto-focus no campo de busca
        const searchField = document.querySelector('input[name="filtro_cliente"]');
        if (searchField && !searchField.value) {
            searchField.focus();
        }

        // Configurar data/hora atual no modal para novo agendamento
        const dataTreinamentoInput = document.getElementById('data_treinamento');
        if (dataTreinamentoInput && !dataTreinamentoInput.value) {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            dataTreinamentoInput.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
        }
    });

    // AJAX Contatos
    function filterContatos(id_cliente, selected_contato = null) {
        const contatoSelect = document.getElementById('id_contato');
        if (!id_cliente) {
            contatoSelect.innerHTML = '<option value="">Aguardando cliente...</option>';
            contatoSelect.disabled = true;
            return;
        }
        fetch('get_contatos_cliente.php?id_cliente=' + id_cliente)
            .then(r => r.json())
            .then(data => {
                contatoSelect.innerHTML = '<option value="">Selecione o contato...</option>';
                data.forEach(c => {
                    const opt = document.createElement('option');
                    opt.value = c.id_contato;
                    opt.textContent = c.nome;
                    if (selected_contato == c.id_contato) opt.selected = true;
                    contatoSelect.appendChild(opt);
                });
                contatoSelect.disabled = false;
            });
    }

    // Função para copiar link do Google Agenda (na tabela)
    let diasDisponibilidadeAtual = [];
    let disponibilidadeFoiCarregada = false;

    let mensagemErroGlobal = null;

    function atualizarBotaoCopiarDisponibilidade() {
        const botao = document.getElementById('btn_copiar_disponibilidade');
        if (!botao) return;

        if (mensagemErroGlobal) {
            botao.disabled = true;
            botao.classList.add('opacity-50');
            botao.title = "Erro Google: " + mensagemErroGlobal;
            botao.innerHTML = '<i class="bi bi-exclamation-octagon me-2"></i>Erro Google';
            return;
        }

        botao.disabled = !disponibilidadeFoiCarregada;
        botao.innerHTML = '<i class="bi bi-whatsapp me-2"></i>Copiar Horas';

        if (botao.disabled) {
            botao.classList.add('opacity-50');
            botao.title = "Carregando disponibilidade do Google...";
        } else {
            botao.classList.remove('opacity-50');
            botao.title = "Copiar horários para o cliente";
        }
    }

    function copiarTextoAreaTransferencia(texto, mensagemSucesso) {
        navigator.clipboard.writeText(texto).then(() => {
            document.getElementById('toastMessage').textContent = mensagemSucesso;
            const toast = new bootstrap.Toast(document.getElementById('copyToast'));
            toast.show();
        }).catch(() => {
            const textArea = document.createElement('textarea');
            textArea.value = texto;
            document.body.appendChild(textArea);
            textArea.select();
            try {
                document.execCommand('copy');
                document.getElementById('toastMessage').textContent = mensagemSucesso;
                const toast = new bootstrap.Toast(document.getElementById('copyToast'));
                toast.show();
            } catch (err) {
                alert('Nao foi possivel copiar. Tente novamente.');
            }
            document.body.removeChild(textArea);
        });
    }

    function atualizarRecursosCliente(id_cliente) {
        const recursosContainer = document.getElementById('recursos_cliente');
        const clienteSelect = document.getElementById('id_cliente');
        if (!recursosContainer || !clienteSelect || !id_cliente) {
            if (recursosContainer) recursosContainer.textContent = 'Selecione um cliente para consultar.';
            return;
        }

        const opcaoCliente = clienteSelect.options[clienteSelect.selectedIndex];
        const recursos = (opcaoCliente?.dataset.recursos || '').trim();
        recursosContainer.textContent = recursos || 'Nenhum recurso informado.';
    }

    function montarMensagemDisponibilidadeCliente(diasDisponiveis) {
        const linhas = [];
        const diasComSlot = diasDisponiveis.filter(dia => Array.isArray(dia.horarios) && dia.horarios.length > 0);

        linhas.push('Olá! Tudo bem? 😊');
        linhas.push('');
        linhas.push('Vamos agendar nosso treinamento? 🚀');
        linhas.push('');
        linhas.push('Veja os horários disponíveis e escolha o que fica melhor para você:');
        linhas.push('');

        if (diasComSlot.length === 0) {
            linhas.push('📅 Nenhum horário disponível para os próximos dias no momento.');
        } else {
            diasDisponiveis.forEach((dia) => {
                const dataLabel = dia.data_label || dia.data || 'Dia';
                const horarios = Array.isArray(dia.horarios) ? dia.horarios : [];
                if (horarios.length > 0) {
                    const horas = horarios.map((slot) => slot.hora).filter(Boolean);
                    linhas.push('📅 ' + dataLabel + ': ' + horas.join(', '));
                } else {
                    linhas.push('📅 ' + dataLabel + ': Sem horários disponíveis.');
                }
            });
        }

        linhas.push('');
        linhas.push('💡 Importante: Como os horários podem ser preenchidos por outros clientes, se possível, me confirme o quanto antes para garantir sua preferência.');
        return linhas.join('\n');
    }

    async function copiarTabelaDisponibilidadeCliente() {
        const botao = document.getElementById('btn_copiar_disponibilidade');
        if (botao) {
            botao.disabled = true;
            botao.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Atualizando...';
        }

        try {
            // Atualizar no momento da cópia para não enviar horários que já passaram.
            const resposta = await fetch('google_calendar_disponibilidade.php?dias=4&duracao_min=60', {
                cache: 'no-store'
            });
            const data = await resposta.json();
            if (!data || !data.success) {
                throw new Error(data && data.message ? data.message : 'Falha ao atualizar disponibilidade.');
            }

            diasDisponibilidadeAtual = data.dias_disponiveis || [];
            disponibilidadeFoiCarregada = true;
            mensagemErroGlobal = null;
            const container = document.getElementById('disponibilidade_resultado');
            if (container) renderDisponibilidade(container, diasDisponibilidadeAtual);

            const mensagem = montarMensagemDisponibilidadeCliente(diasDisponibilidadeAtual);
            copiarTextoAreaTransferencia(mensagem, 'Tabela de horarios copiada para enviar ao cliente.');
        } catch (erro) {
            mensagemErroGlobal = erro.message || 'Erro ao atualizar disponibilidade.';
            disponibilidadeFoiCarregada = false;
            atualizarBotaoCopiarDisponibilidade();
            alert('Não foi possível atualizar os horários: ' + mensagemErroGlobal);
        } finally {
            if (!mensagemErroGlobal) atualizarBotaoCopiarDisponibilidade();
        }
    }

    function renderDisponibilidade(container, diasDisponiveis) {
        container.innerHTML = '';

        if (!Array.isArray(diasDisponiveis) || diasDisponiveis.length === 0) {
            container.innerHTML = '<div class="text-muted">Nenhuma disponibilidade encontrada no periodo.</div>';
            return;
        }

        let totalHorarios = 0;
        let proximoHorario = null;
        diasDisponiveis.forEach((dia) => {
            const bloco = document.createElement('div');
            bloco.className = 'mb-2';

            const titulo = document.createElement('div');
            titulo.className = 'fw-bold text-dark mb-1';
            titulo.textContent = dia.data_label || dia.data || 'Dia';
            bloco.appendChild(titulo);

            const wrap = document.createElement('div');
            wrap.className = 'd-flex flex-wrap gap-1';
            const horarios = Array.isArray(dia.horarios) ? dia.horarios : [];

            if (horarios.length === 0) {
                const vazio = document.createElement('span');
                vazio.className = 'text-muted';
                vazio.textContent = 'Sem horários disponíveis.';
                wrap.appendChild(vazio);
            } else {
                totalHorarios += horarios.length;
                horarios.forEach((slot) => {
                    if (!proximoHorario && slot.datetime_local) {
                        proximoHorario = {
                            datetime_local: slot.datetime_local,
                            data_label: dia.data_label || dia.data || '',
                            hora: slot.hora || '--:--'
                        };
                    }

                    const botao = document.createElement('button');
                    botao.type = 'button';
                    const isProximo = proximoHorario && proximoHorario.datetime_local === slot.datetime_local;
                    botao.className = isProximo ? 'btn btn-sm btn-success' : 'btn btn-sm btn-outline-success';
                    botao.textContent = slot.hora || '--:--';
                    botao.dataset.datetime = slot.datetime_local || '';
                    botao.addEventListener('click', function () {
                        const dataTreinamentoInput = document.getElementById('data_treinamento');
                        if (dataTreinamentoInput && this.dataset.datetime) {
                            dataTreinamentoInput.value = this.dataset.datetime;
                            dataTreinamentoInput.dispatchEvent(new Event('change'));
                        }
                    });
                    wrap.appendChild(botao);
                });
            }

            bloco.appendChild(wrap);
            container.appendChild(bloco);
        });

        if (proximoHorario) {
            const destaque = document.createElement('div');
            destaque.className = 'alert alert-success py-2 px-3 mb-2';
            destaque.innerHTML = '<strong>Proximo horario livre:</strong> ' + proximoHorario.data_label + ' ' + proximoHorario.hora;
            container.insertBefore(destaque, container.firstChild);
        }

        if (totalHorarios === 0) {
            container.insertAdjacentHTML('beforeend', '<div class="text-danger mt-1">Não há horários livres para hoje, amanhã e depois.</div>');
        }
    }

    function carregarDisponibilidadeGoogle() {
        const container = document.getElementById('disponibilidade_resultado');
        const botaoBusca = document.getElementById('btn_buscar_disponibilidade');
        const botaoCopiar = document.getElementById('btn_copiar_disponibilidade');

        if (!container) return;

        // Feedback visual de carregamento
        if (botaoBusca) botaoBusca.disabled = true;
        if (botaoCopiar) {
            botaoCopiar.disabled = true;
            botaoCopiar.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Carregando...';
        }

        container.innerHTML = '<div class="text-muted"><div class="spinner-border spinner-border-sm me-2"></span>Consultando Google Agenda...</div>';

        fetch('google_calendar_disponibilidade.php?dias=4&duracao_min=60', {
            cache: 'no-store'
        })
            .then(r => r.json())
            .then(data => {
                if (!data || !data.success) {
                    mensagemErroGlobal = data && data.message ? data.message : 'Falha ao carregar disponibilidade.';
                    if (container) container.innerHTML = '<div class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>' + mensagemErroGlobal + '</div>';
                    disponibilidadeFoiCarregada = false;
                    return;
                }
                mensagemErroGlobal = null;
                diasDisponibilidadeAtual = data.dias_disponiveis || [];
                disponibilidadeFoiCarregada = true;
                if (container) renderDisponibilidade(container, diasDisponibilidadeAtual);
            })
            .catch((err) => {
                console.error('Erro Google:', err);
                mensagemErroGlobal = "Erro de conexão";
                if (container) container.innerHTML = '<div class="text-danger">Erro na comunicação com o servidor.</div>';
                disponibilidadeFoiCarregada = false;
            })
            .finally(() => {
                if (botaoBusca) botaoBusca.disabled = false;
                if (botaoCopiar) {
                    botaoCopiar.innerHTML = '<i class="bi bi-whatsapp me-2"></i>Copiar Horas';
                }
                atualizarBotaoCopiarDisponibilidade();
            });
    }

    function copiarLinkAgenda(link, clienteNome = '') {
        let message = 'Link copiado para a area de transferencia!';
        if (clienteNome) {
            message = `Link do treinamento (${clienteNome}) copiado!`;
        }
        copiarTextoAreaTransferencia(link, message);
        return;

        navigator.clipboard.writeText(link).then(() => {
            // Atualizar mensagem do toast
            let message = 'Link copiado para a área de transferência!';
            if (clienteNome) {
                message = `Link do treinamento (${clienteNome}) copiado!`;
            }
            document.getElementById('toastMessage').textContent = message;

            // Mostrar toast
            const toast = new bootstrap.Toast(document.getElementById('copyToast'));
            toast.show();
        }).catch(err => {
            console.error('Erro ao copiar: ', err);
            // Fallback para navegadores mais antigos
            const textArea = document.createElement('textarea');
            textArea.value = link;
            document.body.appendChild(textArea);
            textArea.select();
            try {
                document.execCommand('copy');
                document.getElementById('toastMessage').textContent = 'Link copiado!';
                const toast = new bootstrap.Toast(document.getElementById('copyToast'));
                toast.show();
            } catch (err) {
                alert('Não foi possível copiar o link. Por favor, copie manualmente.');
            }
            document.body.removeChild(textArea);
        });
    }

    // Função para copiar link do modal
    function copiarLinkModal() {
        const linkInput = document.getElementById('google_event_link');
        if (linkInput && linkInput.value) {
            copiarLinkAgenda(linkInput.value);
        } else {
            alert('Não há link para copiar. Cole primeiro o link do Google Agenda.');
        }
    }


    // 1. Modal Observação
    document.querySelectorAll('.view-obs-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('view_obs_cliente').innerText = this.dataset.cliente;
            document.getElementById('view_obs_text').innerText = this.dataset.obs;
            new bootstrap.Modal(document.getElementById('modalViewObs')).show();
        });
    });

    // 2. Sincronização Google
    document.querySelectorAll('.sync-google-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.dataset.id;
            const icon = this.querySelector('i');
            const originalClass = icon.className;
            icon.className = 'spinner-border spinner-border-sm';

            fetch('google_calendar_sync.php?id_treinamento=' + id)
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        if (data.already_synced) {
                            alert('Este treinamento já está sincronizado com o Google Agenda.');
                        } else {
                            alert('Sincronizado com sucesso! Evento criado no Google Agenda.');
                        }
                        location.reload();
                    } else if (data.auth_url) {
                        window.location.href = data.auth_url;
                    } else {
                        alert('Erro: ' + data.message);
                        icon.className = originalClass;
                    }
                })
                .catch(error => {
                    alert('Erro na comunicação com o servidor.');
                    icon.className = originalClass;
                });
        });
    });

    // 3. Remover do Google Agenda (Função adicional se necessário)
    document.querySelectorAll('.delete-google-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            if (confirm('Deseja remover este evento do Google Agenda?')) {
                const id = this.dataset.id;
                const eventId = this.dataset.eventId;
                const icon = this.querySelector('i');
                const originalClass = icon.className;
                icon.className = 'spinner-border spinner-border-sm';

                // Você precisará criar um arquivo google_calendar_delete.php para esta função
                fetch('google_calendar_delete.php?id_treinamento=' + id + '&event_id=' + eventId)
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            alert('Evento removido do Google Agenda com sucesso!');
                            location.reload();
                        } else {
                            alert('Erro: ' + data.message);
                            icon.className = originalClass;
                        }
                    })
                    .catch(error => {
                        alert('Erro na comunicação com o servidor.');
                        icon.className = originalClass;
                    });
            }
        });
    });

    // 4. Editar Agendamento - ATUALIZADO COM GOOGLE LINK
    document.querySelectorAll('.edit-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Editar Treinamento';
            document.getElementById('id_treinamento').value = this.dataset.id;
            document.getElementById('id_cliente').value = this.dataset.cliente;
            document.getElementById('tema').value = this.dataset.tema;
            document.getElementById('status').value = 'PENDENTE';
            document.getElementById('data_treinamento').value = this.dataset.data;

            filterContatos(this.dataset.cliente, this.dataset.contato);
            atualizarRecursosCliente(this.dataset.cliente);
            carregarDisponibilidadeGoogle();
            new bootstrap.Modal(document.getElementById('modalTreinamento')).show();
        });
    });




    document.querySelectorAll('.open-finish-modal').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.dataset.id;
            const cliente = this.dataset.cliente;
            const tema = this.dataset.tema;
            const idCliente = this.dataset.idCliente || this.dataset.clienteId || null;
            const apiLink = (this.dataset.apiLink || '').trim();

            if (apiLink !== '') {
                window.open(apiLink, '_blank', 'noopener,noreferrer');
            }

            document.getElementById('modal_id_treinamento').value = id;
            document.getElementById('modal_cliente_info').innerText = cliente + " | " + tema;
            document.getElementById('btn-abrir-avaliacao-efetiva').dataset.idCliente = idCliente || '';
            document.querySelectorAll('.pendencia-opcao').forEach(radio => {
                radio.checked = false;
            });
            document.querySelectorAll('.material-opcao').forEach(radio => {
                radio.checked = false;
            });
            const temaMaterial = document.getElementById('tema_material');
            temaMaterial.value = '';
            temaMaterial.required = false;
            temaMaterial.disabled = true;
            document.getElementById('tema-material-wrap').classList.add('d-none');

            new bootstrap.Modal(document.getElementById('modalEncerrar')).show();
        });
    });

    document.querySelectorAll('.material-opcao').forEach(radio => {
        radio.addEventListener('change', function () {
            const solicitado = document.getElementById('solicitou_material_sim').checked;
            const campo = document.getElementById('tema_material');
            document.getElementById('tema-material-wrap').classList.toggle('d-none', !solicitado);
            campo.required = solicitado;
            campo.disabled = !solicitado;
            if (!solicitado) campo.value = '';
        });
    });

    function abrirAvaliacaoEfetiva(idCliente) {
        if (!idCliente) return;
        const url = `treinamento_efetivo.php?id_cliente=${encodeURIComponent(idCliente)}`;
        window.location.href = url;
    }

    document.getElementById('btn-abrir-avaliacao-efetiva').addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        const idCliente = this.dataset.idCliente;
        if (!idCliente) return;
        bootstrap.Modal.getInstance(document.getElementById('modalEncerrar'))?.hide();
        abrirAvaliacaoEfetiva(idCliente);
    });

    document.getElementById('btn-abrir-avaliacao-efetiva-crm').addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();
        const idCliente = currentClientIdForObs;
        if (!idCliente) return;
        bootstrap.Modal.getInstance(document.getElementById('modalHistoricoCliente'))?.hide();
        abrirAvaliacaoEfetiva(idCliente);
    });

    // 6. Link Manual Google (Ex-Relatorio)
    document.querySelectorAll('.open-google-link-modal').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('google_modal_id_treinamento').value = this.dataset.id;
            document.getElementById('google_modal_cliente_info').innerText = this.dataset.cliente;
            document.getElementById('google_event_link_field').value = this.dataset.googleLink || '';
            new bootstrap.Modal(document.getElementById('modalGoogleLink')).show();
        });
    });



    // 7. WhatsApp Copy
    document.querySelectorAll('.copy-whatsapp-message').forEach(btn => {
        btn.addEventListener('click', function () {
            const msg = this.dataset.message;
            copiarTextoAreaTransferencia(msg, 'Mensagem WhatsApp copiada!');
        });
    });

    // 8. Auto-abrir modal Google se parametro na URL
    const urlParams = new URLSearchParams(window.location.search);
    const autoId = urlParams.get('open_google_modal_id');
    if (autoId) {
        // Aguarda um pouco para os modais estarem prontos
        setTimeout(() => {
            const btn = document.querySelector(`.open-google-link-modal[data-id="${autoId}"]`);
            if (btn) {
                btn.click();
            } else {
                const syncBtn = document.querySelector(`.sync-google-btn[data-id="${autoId}"]`);
                document.getElementById('google_modal_id_treinamento').value = autoId;
                document.getElementById('google_modal_cliente_info').innerText = syncBtn ? syncBtn.dataset.cliente : 'Treinamento';
                const eventLinkField = document.getElementById('google_event_link_field');
                if (eventLinkField) eventLinkField.value = '';
                new bootstrap.Modal(document.getElementById('modalGoogleLink')).show();
            }
        }, 500);
    }

    const btnBuscarDisponibilidade = document.getElementById('btn_buscar_disponibilidade');
    if (btnBuscarDisponibilidade) {
        btnBuscarDisponibilidade.addEventListener('click', carregarDisponibilidadeGoogle);
    }
    const btnCopiarDisponibilidade = document.getElementById('btn_copiar_disponibilidade');
    if (btnCopiarDisponibilidade) {
        btnCopiarDisponibilidade.addEventListener('click', copiarTabelaDisponibilidadeCliente);
    }
    atualizarBotaoCopiarDisponibilidade();

    const modalTreinamento = document.getElementById('modalTreinamento');
    if (modalTreinamento) {
        modalTreinamento.addEventListener('shown.bs.modal', function () {
            carregarDisponibilidadeGoogle();
        });

        // Lógica para mostrar/esconder clientes encerrados
        const flegEncerrados = document.getElementById('mostrar_encerrados_modal');
        if (flegEncerrados) {
            flegEncerrados.addEventListener('change', function() {
                const showAll = this.checked;
                const selectCliente = document.getElementById('id_cliente');
                const options = selectCliente.querySelectorAll('option[data-ativo]');
                
                options.forEach(opt => {
                    const isAtivo = opt.getAttribute('data-ativo') === '1';
                    if (isAtivo) {
                        opt.style.display = '';
                    } else {
                        opt.style.display = showAll ? '' : 'none';
                    }
                });
            });
        }
    }

    // Kanban removido - centralizado no dashboard principal

    carregarDisponibilidadeGoogle();

    // Validação Formulario de Agendamento
    const formAgenda = document.getElementById('formAgendaTreinamento');
    if (formAgenda) {
        formAgenda.addEventListener('submit', function (e) {
            const dataInput = document.getElementById('data_treinamento');
            const dataVal = dataInput ? dataInput.value : '';
            const contatoSelect = document.getElementById('id_contato');

            if (contatoSelect && !contatoSelect.disabled && contatoSelect.value === '') {
                e.preventDefault();
                alert('Atenção: Selecione um contato válido para agendar o treinamento.');
                contatoSelect.focus();
                return false;
            }

            if (dataVal) {
                const dateObj = new Date(dataVal);
                const day = dateObj.getDay(); // 0 is Sunday, 6 is Saturday
                const hours = dateObj.getHours();

                if (day === 0 || day === 6) {
                    const confirmar = confirm('Você está agendando para um final de semana. Tem certeza?');
                    if (!confirmar) {
                        e.preventDefault();
                        dataInput.focus();
                        return false;
                    }
                }

                if (hours < 7 || hours >= 19) {
                    const confirmarHora = confirm('Você está agendando fora do horário comercial habitual. Tem certeza?');
                    if (!confirmarHora) {
                        e.preventDefault();
                        dataInput.focus();
                        return false;
                    }
                }
            }
        });
    }

    // Reset modal quando fechado
    document.getElementById('modalTreinamento').addEventListener('hidden.bs.modal', function () {
        document.getElementById('modalTitle').innerHTML = '<i class="bi bi-calendar-plus me-2"></i>Agendar Treinamento';
        document.getElementById('id_treinamento').value = '';
        this.querySelector('form').reset();
        document.getElementById('recursos_cliente').textContent = 'Selecione um cliente para consultar.';

        // Resetar fleg de encerrados
        const flegEncerrados = document.getElementById('mostrar_encerrados_modal');
        if (flegEncerrados) {
            flegEncerrados.checked = false;
            // Disparar evento change para esconder os encerrados
            flegEncerrados.dispatchEvent(new Event('change'));
        }

        // Resetar contatos
        const contatoSelect = document.getElementById('id_contato');
        contatoSelect.innerHTML = '<option value="">Aguardando cliente...</option>';
        contatoSelect.disabled = true;

        // Resetar data/hora para agora
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        document.getElementById('data_treinamento').value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;

        // Nota: Não resetamos disponibilidadeFoiCarregada aqui para manter o botão "Copiar Horas" da listagem ativo
    });

    // GSAP Entrance
    if (typeof gsap !== 'undefined') {
        gsap.to(".gsap-reveal", { duration: 0.6, opacity: 1, y: 0, stagger: 0.1, ease: "power2.out" });
    } else {
        // Fallback caso GSAP falhe
        document.querySelectorAll('.gsap-reveal').forEach(el => el.style.opacity = '1');
    }

    // Lógica para Histórico do Cliente (Camada extra de CRM)
    let currentClientIdForObs = null;
    let currentClientNameForObs = null;

    document.querySelectorAll('.btn-history-client').forEach(btn => {
        btn.addEventListener('click', function () {
            currentClientIdForObs = this.dataset.id;
            currentClientNameForObs = this.dataset.nome;
            document.getElementById('btn-abrir-avaliacao-efetiva-crm').dataset.idCliente = currentClientIdForObs;
            abrirModalHistorico(currentClientIdForObs, currentClientNameForObs);
        });
    });

    document.querySelectorAll('.btn-open-effective').forEach(btn => {
        btn.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            const idCliente = this.dataset.idCliente;
            if (!idCliente) return;
            abrirAvaliacaoEfetiva(idCliente);
        });
    });

    function abrirModalHistorico(id, nome) {
        document.getElementById('hist_cliente_nome').innerText = nome;
        const container = document.getElementById('hist_obs_container');
        const dashboard = document.getElementById('hist_dashboard_container');
        container.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><p class="mt-2 text-muted">Carregando históricos...</p></div>';
        dashboard.innerHTML = '';

        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalHistoricoCliente')).show();

        fetch(`treinamentos.php?get_observations=1&id_cliente=${id}`)
            .then(r => r.json())
            .then(data => {
                const treinamentosEncerrados = data.filter(obs => String(obs.titulo || '').startsWith('Treinamento Encerrado: '));
                const contagemPorTema = {};
                const contagemPorTipoEncerramento = {
                    'Com Pendência': 0,
                    'Sem Pendência': 0
                };

                treinamentosEncerrados.forEach(obs => {
                    const tema = String(obs.titulo || '').replace(/^Treinamento Encerrado:\s*/i, '').trim();
                    if (tema) {
                        contagemPorTema[tema] = (contagemPorTema[tema] || 0) + 1;
                    }

                    const tipoEncerramento = obs.tipo_encerramento || 'Sem Pendência';
                    if (contagemPorTipoEncerramento.hasOwnProperty(tipoEncerramento)) {
                        contagemPorTipoEncerramento[tipoEncerramento] += 1;
                    }
                });

                const totalEncerrados = treinamentosEncerrados.length;
                const cardsBase = [
                    { label: 'Total encerrados', valor: totalEncerrados, icon: 'bi-journal-check', color: '#4f46e5', gradient: 'linear-gradient(135deg, rgba(79,70,229,0.18), rgba(79,70,229,0.05))' },
                    { label: 'Com pendência', valor: contagemPorTipoEncerramento['Com Pendência'], icon: 'bi-exclamation-triangle', color: '#f59e0b', gradient: 'linear-gradient(135deg, rgba(245,158,11,0.18), rgba(245,158,11,0.05))' },
                    { label: 'Sem pendência', valor: contagemPorTipoEncerramento['Sem Pendência'], icon: 'bi-check-circle', color: '#10b981', gradient: 'linear-gradient(135deg, rgba(16,185,129,0.18), rgba(16,185,129,0.05))' },
                    { label: 'Temas principais', valor: Object.keys(contagemPorTema).length, icon: 'bi-bar-chart', color: '#ef4444', gradient: 'linear-gradient(135deg, rgba(239,68,68,0.18), rgba(239,68,68,0.05))' }
                ];

                const cardsHtml = cardsBase.map((card) => `
                    <div class="col-md-3 col-6">
                        <div class="p-3 rounded-4 border h-100 shadow-sm" style="background: ${card.gradient}; border-color: var(--border-color); box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background: ${card.color}22; color: ${card.color};">
                                    <i class="${card.icon}" style="font-size: 1rem;"></i>
                                </div>
                                <span class="fw-800" style="font-size: 1.5rem; color: var(--text-main);">${card.valor}</span>
                            </div>
                            <div class="small fw-700" style="color: var(--text-main); letter-spacing: 0.02em;">${card.label}</div>
                        </div>
                    </div>
                `).join('');

                const temasHtml = Object.keys(contagemPorTema).length > 0
                    ? Object.entries(contagemPorTema).sort((a, b) => b[1] - a[1]).slice(0, 4).map(([tema, qtd], idx) => {
                        const cores = ['#4f46e5', '#10b981', '#f59e0b', '#ef4444'];
                        const percentual = totalEncerrados > 0 ? Math.round((qtd / totalEncerrados) * 100) : 0;
                        return `
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom" style="border-color: var(--border-color);">
                                <div>
                                    <div class="fw-700 small" style="color: var(--text-main);">${tema}</div>
                                    <div class="text-muted" style="font-size:0.68rem;">${percentual}% do total</div>
                                </div>
                                <span class="badge rounded-pill" style="background:${cores[idx % cores.length]}20; color:${cores[idx % cores.length]}; font-weight:700;">${qtd}</span>
                            </div>
                        `;
                    }).join('')
                    : '<div class="text-muted small py-2">Nenhum tema encerrado registrado.</div>';

                dashboard.innerHTML = `
                    <div class="col-12">
                        <div class="row g-3 mb-2">${cardsHtml}</div>
                    </div>
                    <div class="col-12">
                        <div class="p-3 rounded-4 border shadow-sm" style="background: rgba(15,23,42,0.02); border-color: var(--border-color);">
                            <div class="fw-800 mb-3" style="font-size:0.75rem; color: var(--text-main); text-transform: uppercase; letter-spacing: 0.08em;">Temas mais recorrentes</div>
                            ${temasHtml}
                        </div>
                    </div>
                `;

                if (data.length === 0) {
                    container.innerHTML = '<div class="text-center py-5 opacity-50"><i class="bi bi-journal-x display-4 text-muted"></i><p class="mt-2">Nenhum registro encontrado para este cliente.</p></div>';
                } else {
                    container.innerHTML = '';
                    data.forEach(obs => {
                        const t_color = (obs.tipo == 'PROBLEMA') ? '#ef4444' : ((obs.tipo == 'AJUSTE') ? '#f59e0b' : ((obs.tipo == 'MELHORIA') ? '#10b981' : 'var(--primary)'));
                        const card = `
                            <div class="p-4 mb-3 rounded-4 border" style="background: var(--bg-body); transition: all 0.2s ease;">
                                <div class="d-flex justify-content-between mb-3 align-items-center">
                                    <span class="badge" style="background: ${t_color}15; color: ${t_color}; font-size: 0.65rem; padding: 0.4rem 0.8rem; border-radius: 8px;">${obs.tipo}</span>
                                    <span class="text-muted small" style="font-size: 0.7rem;">${new Date(obs.data_observacao).toLocaleString('pt-BR')}</span>
                                </div>
                                <div class="fw-800 mb-2 title-main" style="font-size: 0.95rem;">${obs.titulo}</div>
                                <div class="text-muted small mb-3" style="line-height: 1.6;">${obs.conteudo.replace(/\n/g, '<br>')}</div>
                                <div class="d-flex justify-content-end align-items-center pt-2 border-top">
                                    <div class="text-muted" style="font-size: 0.65rem;"><i class="bi bi-person me-1"></i>${obs.registrado_por || 'Sistema'}</div>
                                </div>
                            </div>
                        `;
                        container.insertAdjacentHTML('beforeend', card);
                    });
                }
            })
            .catch(err => {
                dashboard.innerHTML = '';
                container.innerHTML = '<div class="alert alert-danger">Erro ao carregar dados.</div>';
            });
    }

    function abrirModalNovaObs() {
        if (!currentClientIdForObs) return;
        document.getElementById('nova_obs_id_cliente').value = currentClientIdForObs;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalNovaObsCliente')).show();
    }
</script>

<script>
    (function () {
        const urlAgendaApi = 'api_gestaopro_bridge.php?endpoint=mesa&usuario=53&secoes=agenda%2Cchamados%2Cclientes';
        const cardAgendaApi = document.getElementById('agenda-api-card');
        const corpoAgendaApi = document.getElementById('agenda-api-linhas');
        const atualizacaoAgendaApi = document.getElementById('agenda-api-atualizacao');
        const avisoAgendaApi = document.getElementById('agenda-api-aviso');
        const botaoAgendaApi = document.getElementById('btn-atualizar-agenda-api');
        const iconeAgendaApi = document.getElementById('agenda-api-icone');
        const agendamentosApiImportados = <?= json_encode($agendamentosApiImportados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const contatosClientesApi = <?= json_encode($contatosClientesApi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const clientesBaseParaVinculo = <?= json_encode($clientesParaVinculoAgenda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const clientesApiVinculados = <?= json_encode($clientesApiVinculados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const clientesApiIdsDuplicados = <?= json_encode($clientesApiIdsDuplicados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const nomesClientesLocaisNormalizados = <?= json_encode($clientesApiNomesLocais, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>.map(normalizarNomeClienteApi);
        const contagemNomesClientesLocais = nomesClientesLocaisNormalizados.reduce((contagem, nome) => {
            contagem[nome] = (contagem[nome] || 0) + 1;
            return contagem;
        }, {});
        const nomesClientesLocais = new Set(nomesClientesLocaisNormalizados.filter(nome => nome && contagemNomesClientesLocais[nome] === 1));
        const integracaoAgendaApiDisponivel = <?= $integracaoAgendaApiDisponivel ? 'true' : 'false' ?>;

        function normalizarNomeClienteApi(valor) {
            return String(valor || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim().toLocaleUpperCase('pt-BR');
        }

        function escaparHtmlAgenda(valor) {
            return String(valor == null ? '' : valor)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function hojeSaoPaulo() {
            const partes = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'America/Sao_Paulo', year: 'numeric', month: '2-digit', day: '2-digit'
            }).formatToParts(new Date());
            const valores = Object.fromEntries(partes.map(parte => [parte.type, parte.value]));
            return `${valores.year}-${valores.month}-${valores.day}`;
        }

        function renderizarAgendaApi(resposta) {
            const dados = resposta && resposta.dados ? resposta.dados : {};
            const hoje = hojeSaoPaulo();
            const eventos = (Array.isArray(dados.agenda) ? dados.agenda : [])
                .filter(evento => /treinamento/i.test(String(evento.TIPOACOMP || '')))
                .filter(evento => String(evento.PENDENTE == null ? '' : evento.PENDENTE).trim().toUpperCase() !== 'F')
                .filter(evento => /^\d{4}-\d{2}-\d{2}$/.test(String(evento.DATA || '')) && evento.DATA >= hoje)
                .filter(evento => !agendamentosApiImportados[String(evento.ID || '')])
                .sort((a, b) => String(a.DATA).localeCompare(String(b.DATA)) || String(a.HORA || '').localeCompare(String(b.HORA || '')));

            if (cardAgendaApi) {
                cardAgendaApi.classList.toggle('d-none', eventos.length === 0);
            }

            if (resposta.contingencia) {
                avisoAgendaApi.className = 'px-3 px-md-4 pt-3';
                avisoAgendaApi.innerHTML = '<div class="alert alert-warning small mb-0">A API não respondeu agora. Exibindo a última agenda disponível em cache.</div>';
            } else {
                avisoAgendaApi.className = 'd-none';
                avisoAgendaApi.textContent = '';
            }

            if (!integracaoAgendaApiDisponivel) {
                avisoAgendaApi.className = 'px-3 px-md-4 pt-3';
                avisoAgendaApi.innerHTML = '<div class="alert alert-danger small mb-0">Não foi possível preparar as colunas locais para registrar as importações. A agenda pode ser consultada, mas não importada.</div>';
            }

            if (eventos.length === 0) {
                corpoAgendaApi.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Nenhum treinamento futuro encontrado na agenda.</td></tr>';
            } else {
                corpoAgendaApi.innerHTML = eventos.map(evento => {
                    const [ano, mes, dia] = String(evento.DATA).split('-');
                    const dataFormatada = `${dia}/${mes}/${ano}`;
                    const idEvento = String(evento.ID || '');
                    const importado = agendamentosApiImportados[idEvento];
                    const idClienteApi = String(evento.ID_CLIENTE || '');
                    const vinculoApiDuplicado = Boolean(clientesApiIdsDuplicados[idClienteApi]);
                    const clienteVinculado = !vinculoApiDuplicado && (Boolean(clientesApiVinculados[idClienteApi]) || nomesClientesLocais.has(normalizarNomeClienteApi(evento.CLIENTE)));
                    let acaoIntegracao = '';
                    if (!integracaoAgendaApiDisponivel) {
                        acaoIntegracao = '<span class="badge bg-secondary">Indisponível</span>';
                    } else if (importado) {
                        const idLocal = escaparHtmlAgenda(importado.id_treinamento);
                        const googleIntegrado = Boolean(importado.google_event_id);
                        acaoIntegracao = `<div class="d-flex flex-column align-items-end gap-1">
                            <span class="badge bg-success">Local #${idLocal}</span>
                            ${googleIntegrado
                                ? '<span class="small text-success">Google sincronizado</span>'
                                : `<form method="post" class="m-0"><input type="hidden" name="id_treinamento_api" value="${idLocal}"><button type="submit" name="integrar_google_agendamento_api" value="1" class="btn btn-sm btn-outline-primary" title="Tentar novamente a integração com o Google Agenda"><i class="bi bi-arrow-repeat me-1"></i>Integrar Google</button></form>`}
                        </div>`;
                    } else if (!clienteVinculado) {
                        acaoIntegracao = `<div class="d-flex flex-column align-items-end gap-1">
                            <span class="badge bg-warning text-dark">Cliente sem vínculo</span>
                            <button type="button" class="btn btn-sm btn-outline-primary btn-vincular-cliente-agenda" data-evento="${escaparHtmlAgenda(idEvento)}" data-id-api="${escaparHtmlAgenda(idClienteApi)}" data-cliente="${escaparHtmlAgenda(evento.CLIENTE || 'Cliente')}" data-data="${escaparHtmlAgenda(dataFormatada)}" data-hora="${escaparHtmlAgenda(evento.HORA || '')}" data-tema="${escaparHtmlAgenda(evento.DESCRICAO || '')}"><i class="bi bi-link-45deg me-1"></i>Vincular cliente</button>
                        </div>`;
                    } else {
                        acaoIntegracao = `<button type="button" class="btn btn-sm btn-outline-success btn-abrir-vinculo-contato" data-evento="${escaparHtmlAgenda(idEvento)}" data-id-api="${escaparHtmlAgenda(idClienteApi)}" data-cliente="${escaparHtmlAgenda(evento.CLIENTE || 'Cliente')}" data-data="${escaparHtmlAgenda(dataFormatada)}" data-hora="${escaparHtmlAgenda(evento.HORA || '')}" data-tema="${escaparHtmlAgenda(evento.DESCRICAO || '')}"><i class="bi bi-cloud-arrow-down me-1"></i>Salvar + Google</button>`;
                    }
                    return `<tr>
                        <td class="ps-3 ps-md-4 fw-semibold">${dataFormatada}</td>
                        <td class="text-nowrap">${escaparHtmlAgenda(evento.HORA || '—')}</td>
                        <td class="fw-semibold">${escaparHtmlAgenda(evento.CLIENTE || 'Cliente não informado')}</td>
                        <td>${escaparHtmlAgenda(evento.DESCRICAO || 'Sem descrição')}</td>
                        <td>${escaparHtmlAgenda(evento.RESPONSAVEL || 'Usuário 53')}</td>
                        <td class="text-end pe-3 pe-md-4 text-muted">#${escaparHtmlAgenda(evento.ID || '—')}</td>
                        <td class="text-end pe-3 pe-md-4">${acaoIntegracao}</td>
                    </tr>`;
                }).join('');
                corpoAgendaApi.querySelectorAll('.btn-abrir-vinculo-contato').forEach(botao => {
                    botao.addEventListener('click', () => {
                        const idApi = botao.dataset.idApi || '';
                        const nomeCliente = botao.dataset.cliente || '';
                        const contatosPorId = contatosClientesApi.filter(contato => contato.id_api === idApi);
                        const contatos = contatosPorId.length ? contatosPorId : contatosClientesApi.filter(contato => normalizarNomeClienteApi(contato.cliente) === normalizarNomeClienteApi(nomeCliente));
                        const selectContato = document.getElementById('id_contato_api');
                        const avisoSemContato = document.getElementById('agenda_contato_sem_opcoes');
                        const confirmar = document.getElementById('btnConfirmarImportacaoAgenda');
                        const seletorCliente = document.getElementById('agenda_cliente_local_select');
                        document.getElementById('agenda_vincular_cliente_container').classList.add('d-none');
                        seletorCliente.disabled = true;
                        seletorCliente.required = false;
                        document.getElementById('agenda_cliente_local_hidden').value = '';
                        selectContato.required = true;
                        document.getElementById('agenda_contato_evento_id').value = botao.dataset.evento || '';
                        document.getElementById('agenda_contato_cliente').textContent = nomeCliente;
                        document.getElementById('agenda_contato_resumo').textContent = `${botao.dataset.data || ''} ${botao.dataset.hora || ''} · ${botao.dataset.tema || ''}`;
                        selectContato.innerHTML = '<option value="">Selecione o contato...</option>';
                        contatos.forEach(contato => {
                            const opcao = document.createElement('option');
                            opcao.value = String(contato.id_contato);
                            opcao.textContent = contato.nome;
                            selectContato.appendChild(opcao);
                        });
                        avisoSemContato.classList.toggle('d-none', contatos.length > 0);
                        confirmar.disabled = contatos.length === 0;
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalVincularContatoAgenda')).show();
                    });
                });
                corpoAgendaApi.querySelectorAll('.btn-vincular-cliente-agenda').forEach(botao => {
                    botao.addEventListener('click', () => {
                        const seletorCliente = document.getElementById('agenda_cliente_local_select');
                        const selectContato = document.getElementById('id_contato_api');
                        const avisoSemContato = document.getElementById('agenda_contato_sem_opcoes');
                        const confirmar = document.getElementById('btnConfirmarImportacaoAgenda');
                        const containerCliente = document.getElementById('agenda_vincular_cliente_container');
                        seletorCliente.innerHTML = '<option value="">Selecione o cliente...</option>';
                        clientesBaseParaVinculo.forEach(cliente => {
                            const opcao = document.createElement('option');
                            opcao.value = String(cliente.id_cliente);
                            opcao.textContent = cliente.fantasia;
                            seletorCliente.appendChild(opcao);
                        });
                        seletorCliente.disabled = false;
                        seletorCliente.required = true;
                        document.getElementById('agenda_cliente_local_hidden').value = '';
                        containerCliente.classList.remove('d-none');
                        selectContato.required = false;
                        selectContato.innerHTML = '<option value="">Contato opcional...</option>';
                        avisoSemContato.textContent = 'Selecione um cliente. O contato é opcional e pode ficar em branco.';
                        avisoSemContato.classList.remove('d-none');
                        confirmar.disabled = false;
                        document.getElementById('agenda_contato_evento_id').value = botao.dataset.evento || '';
                        document.getElementById('agenda_contato_cliente').textContent = botao.dataset.cliente || '';
                        document.getElementById('agenda_contato_resumo').textContent = `${botao.dataset.data || ''} ${botao.dataset.hora || ''} · ${botao.dataset.tema || ''}`;
                        seletorCliente.onchange = function () {
                            const idClienteLocal = this.value;
                            document.getElementById('agenda_cliente_local_hidden').value = idClienteLocal;
                            const contatos = contatosClientesApi.filter(contato => String(contato.id_cliente) === String(idClienteLocal));
                            selectContato.innerHTML = '<option value="">Contato opcional...</option>';
                            contatos.forEach(contato => {
                                const opcao = document.createElement('option');
                                opcao.value = String(contato.id_contato);
                                opcao.textContent = contato.nome;
                                selectContato.appendChild(opcao);
                            });
                            avisoSemContato.textContent = contatos.length
                                ? 'Contato opcional. Selecione um se quiser vinculá-lo ao treinamento.'
                                : 'Este cliente não possui contatos cadastrados; o treinamento será salvo sem contato vinculado.';
                        };
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalVincularContatoAgenda')).show();
                    });
                });
            }

            const origem = resposta.contingencia ? 'Cache de contingência' : (resposta.origem === 'cache' ? 'Cache' : 'API');
            atualizacaoAgendaApi.textContent = `${origem}${resposta.gerado_em ? ' · ' + resposta.gerado_em : ''} · ${eventos.length} futuro(s)`;
        }

        async function carregarAgendaApi(forcar) {
            if (!corpoAgendaApi || !botaoAgendaApi) return;
            botaoAgendaApi.disabled = true;
            iconeAgendaApi.classList.add('spin');
            atualizacaoAgendaApi.textContent = forcar ? 'Atualizando pela API...' : 'Consultando agenda...';
            try {
                const url = urlAgendaApi + (forcar ? '&forcar=1' : '');
                const response = await fetch(url, { cache: 'no-store' });
                const resposta = await response.json();
                if (!response.ok || !resposta.sucesso) {
                    throw new Error(resposta.erro || 'Não foi possível consultar a agenda da API.');
                }
                renderizarAgendaApi(resposta);
            } catch (erro) {
                avisoAgendaApi.className = 'px-3 px-md-4 pt-3';
                avisoAgendaApi.innerHTML = `<div class="alert alert-danger small mb-0">${escaparHtmlAgenda(erro.message || 'Erro ao consultar a agenda.')}</div>`;
                corpoAgendaApi.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Não foi possível carregar os treinamentos da API.</td></tr>';
                atualizacaoAgendaApi.textContent = 'Falha ao atualizar';
            } finally {
                botaoAgendaApi.disabled = false;
                iconeAgendaApi.classList.remove('spin');
            }
        }

        if (botaoAgendaApi) {
            botaoAgendaApi.addEventListener('click', function () { carregarAgendaApi(true); });
            carregarAgendaApi(false);
        }
    })();
</script>

<div class="modal fade" id="modalFaturamentoTreinamentos" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content border-0 shadow-lg" id="formFaturamentoTreinamentos" style="border-radius: 20px;">
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #10234f, #174a79 60%, #0f9f9a);">
                <div>
                    <h5 class="modal-title fw-bold"><i class="bi bi-receipt me-2"></i>Configurar Faturamento</h5>
                    <div class="small opacity-75" id="modalFaturamentoClienteTreinamentos"></div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="id_cliente" id="faturamentoIdClienteTreinamentos">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label small fw-bold text-muted">Emitir NF?</label><select name="emitir_nf" id="faturamentoEmitirNfTreinamentos" class="form-select" onchange="alternarConfiguracaoFaturamentoTreinamentos('nf', this.value)"><option value="">Selecione</option><option value="Não">Não</option><option value="Sim">Sim</option></select></div>
                    <div class="col-md-6"><div id="faturamentoDivNfConfiguradoTreinamentos" style="display:none"><label class="form-label small fw-bold text-muted">Já Configurado?</label><select name="configurado" id="faturamentoNfConfiguradoTreinamentos" class="form-select"><option value="">Selecione</option><option value="Não">Não</option><option value="Sim">Sim</option></select><label for="faturamentoTipoNfTreinamentos" class="form-label small fw-bold text-muted mt-3">Tipo:</label><select name="tipo_nf" id="faturamentoTipoNfTreinamentos" class="form-select" disabled><option value="">Selecione o tipo de documento fiscal</option><option value="NF-e">NF-e</option><option value="NFC-e">NFC-e</option><option value="NFS-e">NFS-e</option><option value="NF-e + NFC-e">NF-e + NFC-e</option><option value="NF-e + NFS-e">NF-e + NFS-e</option><option value="NFC-e + NFS-e">NFC-e + NFS-e</option><option value="NF-e + NFC-e + NFS-e">NF-e + NFC-e + NFS-e</option></select></div></div>
                    <div class="col-md-6"><label class="form-label small fw-bold text-muted">Usará TEF?</label><select name="usar_tef" id="faturamentoUsarTefTreinamentos" class="form-select" onchange="alternarConfiguracaoFaturamentoTreinamentos('tef', this.value)"><option value="">Selecione</option><option value="Não">Não</option><option value="Sim">Sim</option></select></div>
                    <div class="col-md-6"><div id="faturamentoDivTefConfiguradoTreinamentos" style="display:none"><label class="form-label small fw-bold text-muted">TEF já Configurado?</label><select name="tef_configurado" id="faturamentoTefConfiguradoTreinamentos" class="form-select"><option value="">Selecione</option><option value="Não">Não</option><option value="Sim">Sim</option></select></div></div>
                    <div class="col-md-6"><label class="form-label small fw-bold text-muted">Emitir Boletos?</label><select name="emitir_boleto" id="faturamentoEmitirBoletoTreinamentos" class="form-select" onchange="alternarConfiguracaoFaturamentoTreinamentos('boleto', this.value)"><option value="">Selecione</option><option value="Não">Não</option><option value="Sim">Sim</option></select></div>
                    <div class="col-md-6"><div id="faturamentoDivBoletoConfiguradoTreinamentos" style="display:none"><label class="form-label small fw-bold text-muted">Boleto já Configurado?</label><select name="boleto_configurado" id="faturamentoBoletoConfiguradoTreinamentos" class="form-select"><option value="">Selecione</option><option value="Não">Não</option><option value="Sim">Sim</option></select></div></div>
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary fw-bold" id="salvarFaturamentoTreinamentosBtn"><i class="bi bi-check-lg me-1"></i>Salvar</button>
            </div>
        </form>
    </div>
</div>

<script>
function alternarConfiguracaoFaturamentoTreinamentos(tipo, valor) {
    const campos = {
        nf: ['faturamentoDivNfConfiguradoTreinamentos', 'faturamentoNfConfiguradoTreinamentos'],
        tef: ['faturamentoDivTefConfiguradoTreinamentos', 'faturamentoTefConfiguradoTreinamentos'],
        boleto: ['faturamentoDivBoletoConfiguradoTreinamentos', 'faturamentoBoletoConfiguradoTreinamentos']
    };
    const [divId, selectId] = campos[tipo] || [];
    const div = divId ? document.getElementById(divId) : null;
    const select = selectId ? document.getElementById(selectId) : null;
    if (!div || !select) return;
    const deveExibir = valor === 'Sim';
    div.style.display = deveExibir ? 'block' : 'none';
    select.disabled = !deveExibir;
    if (!deveExibir) select.value = '';
    if (tipo === 'nf') {
        const tipoNf = document.getElementById('faturamentoTipoNfTreinamentos');
        tipoNf.disabled = !deveExibir;
        tipoNf.required = deveExibir;
        if (!deveExibir) tipoNf.value = '';
    }
}

function abrirModalFaturamentoTreinamento(botao) {
    document.getElementById('faturamentoIdClienteTreinamentos').value = botao.dataset.id || '';
    document.getElementById('modalFaturamentoClienteTreinamentos').textContent = botao.dataset.cliente || '';
    [
        ['faturamentoEmitirNfTreinamentos', botao.dataset.nf],
        ['faturamentoNfConfiguradoTreinamentos', botao.dataset.nfConfigurado],
        ['faturamentoTipoNfTreinamentos', botao.dataset.tipoNf],
        ['faturamentoUsarTefTreinamentos', botao.dataset.tef],
        ['faturamentoTefConfiguradoTreinamentos', botao.dataset.tefConfigurado],
        ['faturamentoEmitirBoletoTreinamentos', botao.dataset.boleto],
        ['faturamentoBoletoConfiguradoTreinamentos', botao.dataset.boletoConfigurado]
    ].forEach(([id, valor]) => { document.getElementById(id).value = valor || ''; });
    alternarConfiguracaoFaturamentoTreinamentos('nf', botao.dataset.nf || '');
    alternarConfiguracaoFaturamentoTreinamentos('tef', botao.dataset.tef || '');
    alternarConfiguracaoFaturamentoTreinamentos('boleto', botao.dataset.boleto || '');
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFaturamentoTreinamentos')).show();
}

document.getElementById('formFaturamentoTreinamentos').addEventListener('submit', async function (event) {
    event.preventDefault();
    const botaoSalvar = document.getElementById('salvarFaturamentoTreinamentosBtn');
    const textoOriginal = botaoSalvar.innerHTML;
    botaoSalvar.disabled = true;
    botaoSalvar.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Salvando';
    try {
        const resposta = await fetch('salvar_faturamento_cliente.php', {
            method: 'POST',
            body: new FormData(this),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        const dados = await resposta.json();
        if (!resposta.ok || !dados.success) throw new Error(dados.message || 'Não foi possível salvar.');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalFaturamentoTreinamentos')).hide();
        window.location.reload();
    } catch (erro) {
        alert(erro.message || 'Não foi possível salvar as informações.');
    } finally {
        botaoSalvar.disabled = false;
        botaoSalvar.innerHTML = textoOriginal;
    }
});
</script>

<?php include 'footer.php'; ?>
