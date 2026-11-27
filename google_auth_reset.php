<?php
/**
 * google_auth_reset.php
 * Script auxiliar para resetar e reautorizar o token OAuth do Google Agenda e Drive.
 * Acesse via: http://localhost/implanta/google_auth_reset.php
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/google_oauth_token_helper.php';

// ── helpers ──────────────────────────────────────────────────────────────────

function buildRedirectUri(): string
{
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    return $protocol . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?');
}

function makeClient(): Google\Client
{
    $client = new Google\Client();
    $client->setAuthConfig(appGoogleCredentialsPath());
    $client->addScope([Google\Service\Calendar::CALENDAR, Google\Service\Drive::DRIVE_FILE]);
    $client->setAccessType('offline');
    $client->setPrompt('consent');
    $client->setRedirectUri(buildRedirectUri());
    $client->setHttpClient(new \GuzzleHttp\Client(['verify' => false]));
    return $client;
}

// ── lógica principal ──────────────────────────────────────────────────────────

$tokenPath = googleTokenPath();
$message   = '';
$tokenInfo = '';
$tokenValid = false;
$authUrl   = '';

// 1. Apagar token atual (se solicitado)
if (isset($_GET['reset'])) {
    googleForgetToken($tokenPath);
    header('Location: google_auth_reset.php');
    exit;
}

// 2. Trocar code OAuth por token e salvar
if (isset($_GET['code'])) {
    $client = makeClient();
    $token  = $client->fetchAccessTokenWithAuthCode($_GET['code']);
    if (isset($token['error'])) {
        $message = '❌ Erro ao trocar code: ' . ($token['error_description'] ?? $token['error']);
    } else {
        googlePersistToken($client, $token);
        $message = '✅ Token salvo com sucesso! Você já pode fechar esta página e usar o sistema normalmente.';
    }
}

// 3. Verificar token existente e gerar authUrl
$client    = makeClient();
$tokenData = googleLoadTokenData($tokenPath);

if ($tokenData) {
    $client->setAccessToken($tokenData);

    $hasRefresh   = !empty($tokenData['refresh_token']);
    $isExpired    = $client->isAccessTokenExpired();
    $created      = isset($tokenData['created'])
        ? date('d/m/Y H:i:s', $tokenData['created'])
        : 'desconhecido';
    $refreshExpAt = (isset($tokenData['created'], $tokenData['refresh_token_expires_in']))
        ? date('d/m/Y H:i:s', $tokenData['created'] + $tokenData['refresh_token_expires_in'])
        : 'desconhecido';

    if ($hasRefresh && $isExpired) {
        try {
            $newToken = $client->fetchAccessTokenWithRefreshToken($tokenData['refresh_token']);
            if (isset($newToken['error'])) {
                if (googleIsInvalidGrantError($newToken['error'])) {
                    googleForgetToken();
                    $tokenInfo = "⚠️ O acesso ao Google foi revogado ou o token é inválido. O arquivo de token antigo foi removido para sua segurança. Por favor, autorize novamente.";
                } else {
                    $tokenInfo = "⚠️ Erro ao renovar token: " . htmlspecialchars($newToken['error_description'] ?? $newToken['error']);
                }
                $tokenValid = false;
            } else {
                googlePersistToken($client);
                $tokenValid = true;
                $tokenInfo  = "✅ Token renovado automaticamente!<br>Criado em: <strong>$created</strong> | Refresh expira: <strong>$refreshExpAt</strong>";
            }
        } catch (Throwable $e) {
            if (googleIsInvalidGrantError($e)) {
                googleForgetToken();
                $tokenInfo = "⚠️ Falha crítica: O token do Google Agenda foi revogado ou expirou.<br><strong>O arquivo foi limpo. Por favor, clique em Autorizar abaixo.</strong>";
            } else {
                $tokenInfo = "⚠️ Erro técnico ao tentar renovar: " . htmlspecialchars($e->getMessage());
            }
            $tokenValid = false;
        }
    } elseif (!$isExpired) {
        $tokenValid = true;
        $tokenInfo  = "✅ Token válido e ativo.<br>"
                    . "Criado em: <strong>$created</strong> | Refresh expira: <strong>$refreshExpAt</strong><br>"
                    . "Refresh token: " . ($hasRefresh ? '<span class="text-success">presente</span>' : '<span class="text-danger">AUSENTE ⚠️</span>');
    } else {
        $tokenInfo = "❌ Token expirado e sem refresh_token. Reautorize abaixo.<br>Criado em: <strong>$created</strong>";
    }
} else {
    $tokenInfo = '❌ Nenhum token encontrado. Clique em Autorizar para conectar.';
}

$authUrl = $client->createAuthUrl();

require_once __DIR__ . '/header.php';
?>
<div class="container-fluid px-0">
    <div class="modern-header d-flex justify-content-between align-items-end mb-4">
        <div>
            <h1 class="mb-1" style="font-size:1.6rem">
                <i class="bi bi-google me-2" style="color:var(--primary)"></i>Google Agenda e Drive
            </h1>
            <p class="mb-0" style="color:var(--text-muted);font-size:.85rem">Gerenciador de autorização e renovação do token de acesso.</p>
        </div>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Voltar
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-xl-8 col-lg-9">
            <div class="card border-0 shadow-sm">
                <div class="card-header border-bottom px-4 py-3" style="background:var(--bg-card);">
                    <h2 class="mb-0 fs-6 fw-bold" style="color:var(--text-dark)">
                        <i class="bi bi-key me-2" style="color:var(--primary)"></i>Autorização do Google
                    </h2>
                </div>
                <div class="card-body p-4">
                    <?php if ($message): ?>
                        <div class="alert alert-<?= str_contains($message, '✅') ? 'success' : 'danger' ?> border-0">
                            <?= $message ?>
                        </div>
                    <?php endif; ?>

                    <div class="p-3 rounded-3 mb-4" style="background:var(--bg-body);border:1px solid var(--border-color)">
                        <div class="small fw-bold mb-2" style="color:var(--text-dark)">Status atual</div>
                        <div class="small" style="color:var(--text-muted)"><?= $tokenInfo ?></div>
                    </div>

                    <?php if (!$tokenValid): ?>
                        <p class="mb-3" style="color:var(--text-dark)">Clique no botão abaixo para autorizar o acesso ao Google Agenda e Drive.</p>
                        <a href="<?= htmlspecialchars($authUrl) ?>" class="btn btn-success w-100 mb-3">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Autorizar acesso ao Google Agenda e Drive
                        </a>
                    <?php else: ?>
                        <div class="alert alert-success border-0 d-flex align-items-center mb-3">
                            <i class="bi bi-check-circle-fill me-2"></i>
                            <span class="fw-bold">Sistema autorizado. Nenhuma ação necessária.</span>
                        </div>
                        <a href="<?= htmlspecialchars($authUrl) ?>" class="btn btn-outline-primary btn-sm mb-3">
                            <i class="bi bi-arrow-repeat me-1"></i>Reautorizar mesmo assim
                        </a>
                    <?php endif; ?>

                    <hr style="border-color:var(--border-color)">

                    <div>
                        <p class="text-muted small mb-2">Apagar o token e forçar uma nova autorização do zero:</p>
                        <a href="google_auth_reset.php?reset=1"
                           class="btn btn-outline-danger btn-sm"
                           onclick="return confirm('Tem certeza? O token atual será removido e você precisará reautorizar.')">
                            <i class="bi bi-trash3 me-1"></i>Apagar token e reautorizar
                        </a>
                    </div>
                </div>
                <div class="card-footer border-top px-4 py-3 small" style="background:var(--bg-card);color:var(--text-muted)">
                    <strong>Arquivo do token:</strong> <?= htmlspecialchars($tokenPath) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
