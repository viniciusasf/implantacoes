<?php 
require_once 'config.php';
require_once __DIR__ . '/ufs_brasil.php';
require_once 'header.php'; 

// Buscar mapeamento de clientes
$stmt_map = $pdo->query("SELECT id_cliente, id_cliente_api, chamados, anexo FROM clientes WHERE id_cliente_api IS NOT NULL AND id_cliente_api != ''");
$mapa_clientes_local = [];
$mapa_links_chamados = [];
while ($row_map = $stmt_map->fetch(PDO::FETCH_ASSOC)) {
    $mapa_clientes_local[$row_map['id_cliente_api']] = $row_map['id_cliente'];
    
    $link = '';
    if (!empty($row_map['chamados'])) {
        $link = $row_map['chamados'];
    } elseif (!empty($row_map['anexo'])) {
        $base = (strpos($row_map['anexo'], 'http') === 0) ? $row_map['anexo'] : 'https://' . $row_map['anexo'];
        $link = rtrim($base, '?') . '?tab=chamados-abertos';
    }
    if ($link !== '') {
        $mapa_links_chamados[$row_map['id_cliente_api']] = $link;
    }
}

$stmt_retornos = $pdo->query("SELECT id_chamado FROM chamados_retornos");
$chamados_retornos_local = [];
while ($row_retorno = $stmt_retornos->fetch(PDO::FETCH_ASSOC)) {
    $chamados_retornos_local[] = (int)$row_retorno['id_chamado'];
}
?>

<div class="container-fluid px-0">

<!-- PAGE HEADER -->
<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h1 class="mb-1" style="font-size:1.6rem;">
            <i class="bi bi-cloud-arrow-down-fill me-2" style="color:var(--primary)"></i>
            Monitoramento GestãoPro
        </h1>
        <p class="mb-0" style="color:var(--text-muted);font-size:.85rem;" id="subtitulo-monitoramento">
            Dados em tempo real da API <strong>interno.gestaopro.srv.br/api/mesa?usuario=53&secoes=clientes</strong>
        </p>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <div class="btn-group btn-group-sm p-1 rounded-3" style="background:var(--bg-body); border:1px solid var(--border-color);" role="group" id="btn-group-fonte">
            <button type="button" class="btn btn-sm btn-primary fw-bold" id="btn-fonte-mesa" data-fonte="mesa" title="Carregar clientes da Mesa (Vinicius #53)">
                <i class="bi bi-kanban me-1"></i> Mesa (#53)
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary fw-bold" id="btn-fonte-geral" data-fonte="implantacoes" title="Carregar todos os clientes da API Geral de Implantações">
                <i class="bi bi-globe me-1"></i> Geral (/api/implantacoes)
            </button>
        </div>
        <span id="badge-origem" class="badge rounded-pill" style="font-size:.75rem;background:var(--primary-light);color:var(--primary)">—</span>
        <span id="badge-atualizacao" style="font-size:.75rem;color:var(--text-muted)"></span>
        <button id="btn-refresh" class="btn btn-primary btn-sm">
            <i class="bi bi-arrow-clockwise" id="ico-refresh"></i> Atualizar
        </button>
    </div>
</div>

<!-- KPI CARDS -->
<div class="row g-3 mb-4" id="kpi-row">
    <?php
    $kpis = [
        ['id'=>'kpi-andamento','label'=>'Em Andamento',   'icon'=>'bi-play-circle-fill',  'color'=>'info'],
        ['id'=>'kpi-clienteok','label'=>'Cliente OK',     'icon'=>'bi-check-circle',      'color'=>'primary'],
        ['id'=>'kpi-aguardando','label'=>'Aguard. Cliente','icon'=>'bi-hourglass-split',  'color'=>'warning'],
        ['id'=>'kpi-licencas-ativas','label'=>'Licenças Ativas','icon'=>'bi-key-fill', 'color'=>'success'],
        ['id'=>'kpi-total-licencas','label'=>'Total de Licenças','icon'=>'bi-key-fill', 'color'=>'primary'],
    ];
    foreach ($kpis as $k): ?>
    <div class="col-6 col-md">
        <div class="card h-100 border-0">
            <div class="card-body d-flex align-items-center gap-3 p-3">
                <div style="width:44px;height:44px;border-radius:12px;background:var(--<?=$k['color']?>-light);display:flex;align-items:center;justify-content:center;">
                    <i class="bi <?=$k['icon']?>" style="font-size:1.3rem;color:var(--<?=$k['color']?>)"></i>
                </div>
                <div>
                    <div id="<?=$k['id']?>" style="font-size:1.6rem;font-weight:800;color:var(--text-dark);line-height:1">—</div>
                    <div style="font-size:.72rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em"><?=$k['label']?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- FILTROS -->
<div class="card mb-4">
    <div class="card-body py-3 px-4">
        <div class="row g-2 align-items-center">
            <div class="col-md-4">
                <input type="text" id="filtro-busca" class="form-control form-control-sm" placeholder="🔍  Buscar cliente, vendedor, serial...">
            </div>
            <div class="col-md-2">
                <div class="dropdown">
                    <button class="form-select form-select-sm dropdown-toggle w-100 text-start d-flex justify-content-between align-items-center" type="button" id="filtro-status-btn" data-bs-toggle="dropdown" aria-expanded="false">
                        <span id="filtro-status-label" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Todos os status</span>
                    </button>
                    <ul class="dropdown-menu w-100 shadow-sm p-2" aria-labelledby="filtro-status-btn" style="border-radius: var(--radius-md); border-color: var(--border-color); font-size: 0.9rem;" id="filtro-status-menu">
                        <li>
                            <div class="form-check mb-1">
                                <input class="form-check-input filtro-status-cb" type="checkbox" value="ANDAMENTO" id="chk-status-andamento" checked>
                                <label class="form-check-label w-100" for="chk-status-andamento" style="cursor:pointer;">Em Andamento</label>
                            </div>
                        </li>
                        <li>
                            <div class="form-check mb-1">
                                <input class="form-check-input filtro-status-cb" type="checkbox" value="CLIENTE.OK" id="chk-status-cliente-ok" checked>
                                <label class="form-check-label w-100" for="chk-status-cliente-ok" style="cursor:pointer;">Cliente OK</label>
                            </div>
                        </li>
                        <li>
                            <div class="form-check mb-1">
                                <input class="form-check-input filtro-status-cb" type="checkbox" value="RISCO CANC" id="chk-status-risco-canc" checked>
                                <label class="form-check-label w-100" for="chk-status-risco-canc" style="cursor:pointer;">Risco Cancelamento</label>
                            </div>
                        </li>
                        <li>
                            <div class="form-check mb-1">
                                <input class="form-check-input filtro-status-cb" type="checkbox" value="AGUARD.CLI" id="chk-status-aguardando" checked>
                                <label class="form-check-label w-100" for="chk-status-aguardando" style="cursor:pointer;">Aguard. Cliente</label>
                            </div>
                        </li>
                        <li>
                            <div class="form-check mb-1">
                                <input class="form-check-input filtro-status-cb" type="checkbox" value="OUTROS" id="chk-status-outros" checked>
                                <label class="form-check-label w-100" for="chk-status-outros" style="cursor:pointer;">Outros / Sem Status</label>
                            </div>
                        </li>
                        <li>
                            <div class="form-check mb-0">
                                <input class="form-check-input filtro-status-cb" type="checkbox" value="ENCERRADA" id="chk-status-encerrada">
                                <label class="form-check-label w-100" for="chk-status-encerrada" style="cursor:pointer;">Encerrada</label>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="col-md-2">
                <select id="filtro-vendedor" class="form-select form-select-sm">
                    <option value="">Todos os vendedores</option>
                </select>
            </div>
            <div class="col-md-2">
                <select id="filtro-nuvem" class="form-select form-select-sm">
                    <option value="">Nuvem / Local</option>
                    <option value="T">Nuvem</option>
                    <option value="F">Local</option>
                </select>
            </div>
            <div class="col-md-2 text-end">
                <span id="lbl-contagem" style="font-size:.8rem;color:var(--text-muted)">—</span>
            </div>
        </div>
    </div>
</div>

<!-- TABELA -->
<div class="card">
    <div class="card-body p-0">
        <div id="estado-carregando" class="text-center py-5">
            <div class="spinner-border" style="color:var(--primary)" role="status"></div>
            <p class="mt-3 mb-0" style="color:var(--text-muted)">Buscando dados da API...</p>
        </div>
        <div id="estado-erro" class="text-center py-5 d-none">
            <i class="bi bi-exclamation-triangle-fill" style="font-size:2.5rem;color:var(--danger)"></i>
            <p class="mt-3 mb-1 fw-bold">Não foi possível carregar os dados</p>
            <p id="msg-erro" style="color:var(--text-muted);font-size:.85rem"></p>
        </div>
        <div id="wrapper-tabela" class="d-none">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="tabela-gp">
                    <thead>
                        <tr style="background:var(--bg-body);font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted)">
                            <th class="px-4 py-3 sortable" data-col="FANTASIA">Cliente <i class="bi bi-chevron-expand ms-1"></i></th>
                            <th class="py-3 sortable" data-col="STATUS_IMPLANTACAO">Status <i class="bi bi-chevron-expand ms-1"></i></th>
                            <th class="py-3 sortable" data-col="SERIAL">Serial <i class="bi bi-chevron-expand ms-1"></i></th>
                            <th class="py-3 sortable" data-col="VENDEDOR">Consultor <i class="bi bi-chevron-expand ms-1"></i></th>
                            <th class="py-3 sortable" data-col="SERVIDOR">Servidor <i class="bi bi-chevron-expand ms-1"></i></th>
                            <th class="py-3 sortable" data-col="NUM_LICENCAS" style="text-align:center">Licenças <i class="bi bi-chevron-expand ms-1"></i></th>
                            <th class="py-3 sortable" data-col="SITUACAO">Situação <i class="bi bi-chevron-expand ms-1"></i></th>
                            <th class="py-3" style="text-align:center">Chamados</th>
                            <th class="py-3" style="text-align:center">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-gp"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

</div><!-- /container-fluid -->

<div class="modal fade" id="modalUsoClienteGP" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content gp-usage-modal">
            <div class="modal-header gp-usage-head">
                <div class="gp-usage-heading">
                    <div class="gp-usage-mark"><i class="bi bi-activity"></i></div>
                    <div><span class="gp-usage-kicker">GESTAOPRO / ATIVIDADE</span><h5 class="gp-usage-title" id="modalUsoClienteGPTitulo">Uso do cliente</h5><div class="gp-usage-status" id="modalUsoClienteGPStatus">Consulta atualizada pela API da mesa</div></div>
                </div>
                <span class="gp-usage-live"><span class="gp-usage-live-dot"></span> Atualiza&ccedil;&atilde;o for&ccedil;ada</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body gp-usage-body" id="modalUsoClienteGPBody"></div>
        </div>
    </div>
</div>

<style>

.gp-usage-modal { border:1px solid var(--border-color); border-radius:22px; overflow:hidden; background:var(--bg-card); box-shadow:0 24px 80px rgba(15,23,42,.28); }
.gp-usage-head { min-height:116px; padding:22px 26px; border:0; color:#fff; background:radial-gradient(circle at 88% 0%,rgba(45,212,191,.28),transparent 28%),linear-gradient(125deg,#182353 0%,#273b83 58%,#3155a5 100%); }
.gp-usage-head .btn-close { filter:invert(1); opacity:.82; }
.gp-usage-heading { display:flex; align-items:center; gap:15px; min-width:0; }
.gp-usage-mark { display:grid; place-items:center; flex:0 0 48px; height:48px; border:1px solid rgba(255,255,255,.22); border-radius:15px; color:#b8fff2; background:rgba(255,255,255,.12); font-size:1.3rem; }
.gp-usage-kicker { display:block; margin-bottom:4px; color:#b8c6f3; font-size:.64rem; font-weight:800; letter-spacing:.16em; }
.gp-usage-title { margin:0; color:#fff; font-size:1.18rem; font-weight:750; letter-spacing:-.02em; }
.gp-usage-status { margin-top:4px; color:#d4defa; font-size:.76rem; }
.gp-usage-live { display:inline-flex; align-items:center; gap:8px; margin:0 20px 0 auto; padding:7px 11px; border:1px solid rgba(255,255,255,.2); border-radius:999px; color:#eef2ff; background:rgba(255,255,255,.1); font-size:.72rem; white-space:nowrap; }
.gp-usage-live-dot { width:7px; height:7px; border-radius:50%; background:#5eead4; box-shadow:0 0 0 4px rgba(94,234,212,.15); }
.gp-usage-body { padding:24px 26px 28px; background:var(--bg-body); }
.gp-usage-toolbar { display:flex; align-items:end; justify-content:space-between; gap:12px; margin-bottom:16px; }
.gp-usage-section-kicker { color:var(--primary); font-size:.62rem; font-weight:800; letter-spacing:.14em; text-transform:uppercase; }
.gp-usage-section-title { margin:4px 0 0; color:var(--text-dark); font-size:1rem; font-weight:750; }
.gp-usage-period { display:inline-flex; align-items:center; gap:7px; padding:8px 11px; border:1px solid var(--border-color); border-radius:10px; color:var(--text-muted); background:var(--bg-card); font-size:.74rem; white-space:nowrap; }
.gp-usage-kpis { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:11px; margin-bottom:19px; }
.gp-usage-card { position:relative; display:flex; align-items:center; gap:11px; min-width:0; min-height:86px; padding:14px 12px; overflow:hidden; border:1px solid var(--border-color); border-radius:15px; background:var(--bg-card); animation:gpUsageEnter .36s both; }
.gp-usage-metrics { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:9px; }
.gp-usage-card:before { position:absolute; inset:0 auto 0 0; width:3px; background:var(--usage-accent,var(--primary)); content:""; }
.gp-usage-card-icon { display:grid; place-items:center; flex:0 0 34px; height:34px; border-radius:11px; color:var(--usage-accent,var(--primary)); background:rgba(67,97,238,.10); font-size:.95rem; }
.gp-usage-card-copy { min-width:0; }
.gp-usage-card-label { display:block; color:var(--text-muted); font-size:.66rem; line-height:1.25; }
.gp-usage-card-value { display:block; margin-top:5px; overflow:hidden; color:var(--text-dark); font-size:.98rem; font-weight:800; line-height:1.1; text-overflow:ellipsis; white-space:nowrap; }
.gp-usage-panel { margin-top:14px; padding:17px 18px; border:1px solid var(--border-color); border-radius:16px; background:var(--bg-card); }
.gp-usage-panel-head { display:flex; align-items:center; gap:10px; margin-bottom:13px; }
.gp-usage-panel-icon { display:grid; place-items:center; flex:0 0 31px; height:31px; border-radius:10px; color:var(--primary); background:var(--primary-light); }
.gp-usage-panel-title { margin:0; color:var(--text-dark); font-size:.86rem; font-weight:750; }
.gp-usage-panel-note { margin-left:auto; color:var(--text-muted); font-size:.7rem; }
.gp-usage-fields { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:9px; }
.gp-usage-field { min-width:0; padding:10px 12px; border:1px solid var(--border-color); border-radius:11px; background:var(--bg-body); }
.gp-usage-field-label { display:block; margin-bottom:4px; color:var(--text-muted); font-size:.66rem; }
.gp-usage-field-value { display:block; overflow-wrap:anywhere; color:var(--text-dark); font-size:.78rem; font-weight:650; }
.gp-usage-table-wrap { overflow:auto; border:1px solid var(--border-color); border-radius:11px; }
.gp-usage-table { min-width:520px; margin:0; color:var(--text-dark); font-size:.77rem; }
.gp-usage-table thead th { padding:10px 12px; border-bottom:1px solid var(--border-color); color:var(--text-muted); background:var(--bg-body); font-size:.64rem; letter-spacing:.06em; text-transform:uppercase; }
.gp-usage-table tbody td { padding:10px 12px; border-color:var(--border-color); }
.gp-usage-raw { margin-top:15px; border-top:1px solid var(--border-color); padding-top:12px; }
.gp-usage-raw summary { color:var(--text-muted); cursor:pointer; font-size:.75rem; font-weight:650; }
.gp-usage-raw pre { max-height:280px; margin:12px 0 0; padding:14px; overflow:auto; border:1px solid var(--border-color); border-radius:12px; color:var(--text-dark); background:var(--bg-body); font-size:.72rem; white-space:pre-wrap; }
.gp-usage-state { display:grid; min-height:230px; place-content:center; justify-items:center; gap:12px; color:var(--text-muted); text-align:center; }
.gp-usage-state-icon { display:grid; place-items:center; width:50px; height:50px; border-radius:16px; color:var(--primary); background:var(--primary-light); font-size:1.2rem; }
.gp-usage-state.is-error .gp-usage-state-icon { color:var(--danger); background:var(--danger-light); }
@keyframes gpUsageEnter { from { opacity:0; transform:translateY(7px); } to { opacity:1; transform:translateY(0); } }
@media (max-width:1100px) { .gp-usage-kpis { grid-template-columns:repeat(3,minmax(0,1fr)); } .gp-usage-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); } }
@media (max-width:575px) {
    .gp-usage-head { align-items:flex-start; padding:17px 16px; }
    .gp-usage-heading { gap:10px; }
    .gp-usage-mark { flex-basis:40px; height:40px; border-radius:12px; }
    .gp-usage-title { font-size:1rem; }
    .gp-usage-live { display:none; }
    .gp-usage-body { padding:17px 14px 20px; }
    .gp-usage-kpis { grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
    .gp-usage-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
    .gp-usage-card { min-height:76px; padding:11px 9px; gap:8px; }
    .gp-usage-card-icon { flex-basis:30px; height:30px; }
    .gp-usage-card-label { font-size:.62rem; }
    .gp-usage-card-value { font-size:.87rem; }
    .gp-usage-fields { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .gp-usage-toolbar { align-items:flex-start; flex-direction:column; }
    .gp-usage-panel { padding:14px 12px; }
}
@media (prefers-reduced-motion:reduce) { .gp-usage-card { animation:none; } }

.sortable { cursor:pointer; user-select:none; }
.sortable:hover { color:var(--primary) !important; }
.badge-status { font-size:.68rem; font-weight:700; padding:4px 10px; border-radius:20px; letter-spacing:.04em; }
.badge-andamento  { background:var(--info-light);    color:var(--info);    }
.badge-aguardando { background:var(--warning-light); color:var(--warning); }
.badge-clienteok  { background:var(--success-light); color:var(--success); }
.badge-encerrada  { background:var(--success-light); color:var(--success); }
.badge-outros     { background:var(--primary-light); color:var(--primary); }
.ddu-chip { display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:8px; font-weight:700; font-size:.8rem; }
.ddu-neg  { background:var(--danger-light);  color:var(--danger);  }
.ddu-zero { background:var(--warning-light); color:var(--warning); }
.ddu-pos  { background:var(--success-light); color:var(--success); }
#tabela-gp tbody tr { transition:background .15s; }
#tabela-gp tbody tr td:first-child { padding-left:1.5rem; }

.btn-agendar-gp {
    background: rgba(124,58,237,0.12);
    color: #7c3aed;
    border: 1px solid rgba(124,58,237,0.3);
    font-size: .72rem;
    padding: 3px 8px;
    border-radius: 7px;
    white-space: nowrap;
    font-weight: 600;
    transition: all 0.2s;
}
.btn-agendar-gp:hover {
    background: #7c3aed;
    color: #fff;
}
[data-theme="dark"] .btn-agendar-gp {
    background: rgba(167, 139, 250, 0.15);
    color: #c4b5fd;
    border-color: rgba(167, 139, 250, 0.3);
}
[data-theme="dark"] .btn-agendar-gp:hover {
    background: #8b5cf6;
    color: #fff;
    border-color: #8b5cf6;
}
</style>

<script>
const MAPA_CLIENTES_LOCAL = <?php echo json_encode($mapa_clientes_local); ?>;
const MAPA_LINKS_CHAMADOS = <?php echo json_encode($mapa_links_chamados); ?>;
const CHAMADOS_BAIXADOS = <?php echo json_encode($chamados_retornos_local); ?>;
const CHAMADOS_STATUS_WHATSAPP = ['Aguardando Desenvolvimento','Aguardando Autorização','Aguardando Fila','Aguardando Cliente','Aguardando Testes','Resolvido','Encerrado'];
const CHAMADOS_STATUS_FECHADOS = ['Resolvido','Encerrado','Cancelado'];

(function(){
    let todosRegistros = [];
    let sortCol = 'FANTASIA', sortAsc = true;

    // ── helpers ────────────────────────────────────────────────────────────────
    function fmtData(iso){
        if (!iso) return '<span style="color:var(--text-muted)">—</span>';
        const d = new Date(iso);
        return d.toLocaleDateString('pt-BR');
    }

    function fmtDataTexto(iso){
        if (!iso) return 'Sem previsão de retorno';
        return new Date(iso).toLocaleDateString('pt-BR');
    }
    function escapeHtml(text){
        return String(text||'')
            .replace(/&/g,'&amp;')
            .replace(/"/g,'&quot;')
            .replace(/'/g,'&#39;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;');
    }
    function escapeHtmlAttribute(text){
        return String(text||'')
            .replace(/&/g,'&amp;')
            .replace(/"/g,'&quot;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;')
            .replace(/\r?\n/g,'&#13;&#10;');
    }

    function copiarTextoAreaTransferencia(texto, mensagemSucesso){
        if(navigator.clipboard && window.isSecureContext){
            navigator.clipboard.writeText(texto).then(()=>alert(mensagemSucesso)).catch(()=>fallbackCopy(texto, mensagemSucesso));
        } else {
            fallbackCopy(texto, mensagemSucesso);
        }
    }

    function fallbackCopy(texto, mensagemSucesso){
        const textarea = document.createElement('textarea');
        textarea.value = texto;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();
        try {
            document.execCommand('copy');
            alert(mensagemSucesso);
        } catch (e) {
            alert('Erro ao copiar mensagem para o WhatsApp.');
        }
        document.body.removeChild(textarea);
    }

    function badgeStatus(s){
        if (!s || s === 'OUTROS') return '<span class="badge-status badge-outros">—</span>';
        const mapa = {
            'ANDAMENTO':'badge-andamento',
            'AGUARD.CLI':'badge-aguardando',
            'CLIENTE.OK':'badge-clienteok',
            'ENCERRADA':'badge-encerrada',
            'RISCO CANC':'badge-aguardando',
            'VALIDACAO':'badge-andamento',
        };
        const cls = mapa[s] || 'badge-outros';
        let label = s.charAt(0)+s.slice(1).toLowerCase();
        if (s === 'AGUARD.CLI') label = 'Aguard. Cliente';
        if (s === 'CLIENTE.OK') label = 'Cliente OK';
        if (s === 'RISCO CANC') label = 'Risco Canc';
        if (s === 'VALIDACAO') label = 'Em validação';
        return `<span class="badge-status ${cls}">${label}</span>`;
    }

    function chipDDU(v){
        const cls = v < 0 ? 'ddu-neg' : (v === 0 ? 'ddu-zero' : 'ddu-pos');
        return `<span class="ddu-chip ${cls}">${v}</span>`;
    }

    function iconeNuvem(v){
        if (v === 'T') return '<i class="bi bi-cloud-fill" style="color:var(--info)" title="Nuvem"></i>';
        if (v === 'F') return '<i class="bi bi-hdd-fill" style="color:var(--text-muted)" title="Local"></i>';
        return '<span style="color:var(--text-muted)">—</span>';
    }

    function obterNumeroLicencas(cliente){
        if ('NUMLIC' in cliente || 'NUMLIC_GPT' in cliente) {
            const numLic = Number(cliente.NUMLIC ?? 0);
            const numLicGpt = Number(cliente.NUMLIC_GPT ?? 0);
            return (Number.isFinite(numLic) ? numLic : 0) + (Number.isFinite(numLicGpt) ? numLicGpt : 0);
        }

        const campos = ['NUMLIC_GPT', 'NUMLIC', 'NUM_LICENCAS', 'LICENCAS', 'NUM_LICENCIAS'];
        let valorExplicito = null;
        for (const campo of campos) {
            const valor = cliente[campo];
            if (valor === null || valor === undefined || String(valor).trim() === '') continue;
            const numero = Number(valor);
            if (!Number.isFinite(numero)) continue;
            if (valorExplicito === null) valorExplicito = numero;
            if (numero !== 0) return numero;
        }
        return valorExplicito ?? 0;
    }
    function nomeConsultor(row){
        const v  = (row.VENDEDOR  || '').trim();
        const v2 = (row.VENDEDOR2 || '').trim();
        if (v && v2) return `${v} <small style="color:var(--text-muted)">/ ${v2}</small>`;
        return v || v2 || '<span style="color:var(--text-muted)">—</span>';
    }

    // ── render ─────────────────────────────────────────────────────────────────
    function renderTabela(lista){
        const tbody = document.getElementById('tbody-gp');
        if (!lista.length){
            tbody.innerHTML = `<tr><td colspan="8" class="text-center py-5" style="color:var(--text-muted)">Nenhum registro encontrado.</td></tr>`;
            document.getElementById('lbl-contagem').textContent = '0 registros';
            return;
        }

        // Ordenação
        lista.sort((a,b)=>{
            // Priorizar clientes com botão de chamados visível
            const aTemBtn = window.chamadosValidos && window.chamadosValidos[a.ID_CLIENTE] && MAPA_LINKS_CHAMADOS[a.ID_CLIENTE] ? 1 : 0;
            const bTemBtn = window.chamadosValidos && window.chamadosValidos[b.ID_CLIENTE] && MAPA_LINKS_CHAMADOS[b.ID_CLIENTE] ? 1 : 0;
            
            if (aTemBtn !== bTemBtn) {
                return bTemBtn - aTemBtn;
            }

            let va = a[sortCol] ?? '', vb = b[sortCol] ?? '';
            if (typeof va === 'number') return sortAsc ? va-vb : vb-va;
            return sortAsc ? String(va).localeCompare(String(vb),'pt-BR') : String(vb).localeCompare(String(va),'pt-BR');
        });

        tbody.innerHTML = lista.map(r => {
            const isVinculado = MAPA_CLIENTES_LOCAL[r.ID_CLIENTE];
            const btnLink = isVinculado ? 
                `<a href="clientes.php?busca=${encodeURIComponent(r.FANTASIA || r.RAZAOSOCIAL)}" target="_blank" class="btn btn-sm btn-outline-primary ms-auto" style="padding:2px 6px; font-size:.7rem" title="Acessar Cliente Local"><i class="bi bi-link-45deg"></i> Vinculado</a>` : '';
            
            const localId = MAPA_CLIENTES_LOCAL[r.ID_CLIENTE] || 0;
            const nomeCliente = r.FANTASIA || r.RAZAOSOCIAL || '';
            const vendedorCliente = r.VENDEDOR || r.RESPONSAVEL || '';
            const servidorCliente = r.SERVIDOR || r.SERVIDORNUVEM || '';
            const dataInicioPadrao = r.DATA_INICIO || r.INICIO || r.DATAINICIO || '';
            const licencasCliente = r.NUM_LICENCAS ?? obterNumeroLicencas(r);
            const situacoesOriginais = (Array.isArray(r.SITUACAO) ? r.SITUACAO : [r.SITUACAO || 'Normal'])
                .map(situacao => String(situacao || '').trim())
                .filter(Boolean);
            const flagAtivaRender = valor => ['T', '1', 'TRUE', 'S', 'SIM', 'Y', 'YES'].includes(String(valor ?? '').trim().toUpperCase());
            const situacoesNormalizadas = situacoesOriginais.join(' | ').toLocaleLowerCase('pt-BR');
            const continuidadeInterrompida = flagAtivaRender(
                r.CONTINUIDADE_INTERROMPIDA
                ?? r.CONTINUIDADE_INTERRUPPIDA
                ?? r.CONTINUIDADEINTERRUPPIDA
            )
                || /continuidade\s+interrompida/i.test(situacoesNormalizadas);
            const financeiroAtrasado = flagAtivaRender(r.FINANCEIRO_ATRASO ?? r.FINANCEIRO_ATRASADO ?? r.FINANCEIROATRASO)
                || /financeiro\s+atrasado/i.test(situacoesNormalizadas);
            const situacoesCliente = [];
            if (continuidadeInterrompida) situacoesCliente.push('Continuidade interrompida');
            if (financeiroAtrasado) situacoesCliente.push('Financeiro atrasado');
            situacoesOriginais.filter(texto => {
                const normalizado = texto.toLocaleLowerCase('pt-BR');
                return !normalizado.includes('continuidade interrompida')
                    && !normalizado.includes('financeiro atrasado')
                    && normalizado !== 'normal';
            }).forEach(texto => situacoesCliente.push(texto));
            if (!situacoesCliente.length) situacoesCliente.push('Normal');
            const situacaoTexto = situacoesCliente.join(' e ');
            const situacaoNormalizada = situacaoTexto.toLocaleLowerCase('pt-BR');
            const classeSituacao = situacaoNormalizada.includes('financeiro atrasado')
                ? 'bg-danger-subtle text-danger-emphasis'
                : (situacaoNormalizada.includes('continuidade interrompida')
                    ? 'bg-warning-subtle text-warning-emphasis'
                    : 'bg-success-subtle text-success-emphasis');
            const badgesSituacao = `<span class="badge ${classeSituacao}">${escapeHtml(situacaoTexto || 'Normal')}</span>`;
            const licencasApi = licencasCliente;
            const dadosAtualizacao = {
                fantasia: nomeCliente,
                vendedor: r.VENDEDOR || r.VENDEDOR2 || r.RESPONSAVEL || '',
                servidor: servidorCliente,
                num_licencas: licencasApi,
                plano: r.PLANO || '',
                serial: r.SERIAL || '',
                cnpj: r.CNPJ || r.CNPJ_CPF || r.DOCUMENTO || ''
            };
            const btnAtualizar = isVinculado ? `<button type="button" class="btn btn-sm btn-outline-warning fw-bold btn-atualizar-cliente-gp" data-id-cliente-api="${escapeHtmlAttribute(String(r.ID_CLIENTE || ''))}" data-dados="${escapeHtmlAttribute(JSON.stringify(dadosAtualizacao))}" title="Atualizar cadastro local com os dados da API"><i class="bi bi-arrow-repeat me-1"></i>Atualizar</button>` : '';
            const idClienteApiUso = String(r.ID_CLIENTE || r.ID_CLIENTE_API || '');
            const btnUso = /^\d+$/.test(idClienteApiUso) ? `<button type="button" class="btn btn-sm btn-outline-primary fw-bold btn-uso-cliente-gp" data-id-cliente-api="${escapeHtmlAttribute(idClienteApiUso)}" data-cliente="${escapeHtmlAttribute(nomeCliente)}" title="Ver detalhes de uso do cliente"><i class="bi bi-activity me-1"></i>Uso</button>` : '';


            const btnCadastrar = !isVinculado ? `<button class="btn btn-sm btn-success fw-bold btn-cadastrar-gp" data-nome="${escapeHtmlAttribute(nomeCliente)}" data-vendedor="${escapeHtmlAttribute(vendedorCliente)}" data-servidor="${escapeHtmlAttribute(servidorCliente)}" data-id-cliente-api="${escapeHtmlAttribute(String(r.ID_CLIENTE || ''))}" data-data-inicio="${escapeHtmlAttribute(dataInicioPadrao)}" data-licencas="${escapeHtmlAttribute(String(licencasCliente))}" data-plano="${escapeHtmlAttribute(String(r.PLANO || ''))}" data-recursos="${escapeHtmlAttribute(String(r.RECURSOS || ''))}" data-serial="${escapeHtmlAttribute(String(r.SERIAL || ''))}" data-cnpj="${escapeHtmlAttribute(String(r.CNPJ || r.CNPJ_CPF || r.DOCUMENTO || ''))}" data-uf="${escapeHtmlAttribute(String(r.UF || r.uf || ''))}" title="Cadastrar cliente local">
                    <i class="bi bi-plus-circle me-1"></i>Cadastrar
                </button>` : '';
                
            const chamadosSuporte = (window.chamadosByCliente && window.chamadosByCliente[r.ID_CLIENTE]) || [];
            const chamadosEmAberto = chamadosSuporte.filter(ch => !CHAMADOS_STATUS_FECHADOS.includes(ch.CHAMADO_STATUS));
            const totalChamados = chamadosEmAberto.length;
            const chamadosAguardandoTesteValidados = chamadosSuporte.filter(ch => ch.CHAMADO_STATUS === 'Aguardando Testes' && CHAMADOS_BAIXADOS.includes(parseInt(ch.ID)));
            let btnEnviarResolvidos = '';
            if (chamadosAguardandoTesteValidados.length > 0) {
                const msgResolvidos = criarMensagemWhatsappResolvidos(r.FANTASIA || r.RAZAOSOCIAL, chamadosAguardandoTesteValidados);
                btnEnviarResolvidos = `<button type="button" class="btn btn-sm btn-outline-info fw-bold copy-chamados-whatsapp ms-1"
                        style="font-size: 0.72rem; white-space: nowrap; padding:3px 8px; border-radius:7px;"
                        data-bs-toggle="tooltip" data-bs-title="Enviar Chamados Resolvidos"
                        data-message="${escapeHtmlAttribute(msgResolvidos)}"
                        data-cliente="${escapeHtmlAttribute(r.FANTASIA || r.RAZAOSOCIAL)}"
                        title="Enviar Chamados Resolvidos">
                    <i class="bi bi-send"></i>
                </button>`;
            }

            return `
            <tr>
                <td class="py-3" style="padding-left:1.5rem">
                    <div class="d-flex align-items-center gap-2">
                        <div style="min-width:0; flex:1;">
                            <div style="font-weight:600;color:var(--text-dark);font-size:.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${nomeCliente || '—'}</div>
                            <div style="font-size:.72rem;color:var(--text-muted)">${r.SERIAL || ''}</div>
                        </div>
                        ${btnLink}
                    </div>
                </td>
                <td>${badgeStatus(r.STATUS_IMPLANTACAO)}</td>
                <td style="font-size:.82rem;font-family:monospace;">${escapeHtml(r.SERIAL || '—')}</td>
                <td style="font-size:.82rem">${nomeConsultor(r)}</td>
                <td><span style="font-size:.78rem;font-family:monospace;background:var(--bg-body);padding:2px 8px;border-radius:6px">${r.SERVIDOR || '—'}</span></td>
                <td style="text-align:center;font-size:.82rem;font-weight:600;">
                    ${licencasCliente}
                </td>
                <td><div class="d-flex flex-wrap gap-1">${badgesSituacao}</div></td>
                <td style="text-align:center;font-size:.82rem;font-weight:600;color:var(--primary);">
                    ${totalChamados}
                </td>
                <td style="text-align:center">
                    <div class="d-flex justify-content-center align-items-center flex-nowrap gap-1">
                        ${btnCadastrar}                        
                        ${btnAtualizar}
                        ${btnUso}
                        ${btnEnviarResolvidos}
                    </div>
                </td>
            </tr>
            `;
        }).join('');

        document.getElementById('lbl-contagem').textContent = `${lista.length} registro${lista.length!==1?'s':''}`;
    }

    // ── filtros ────────────────────────────────────────────────────────────────
    function aplicarFiltros(){
        const busca    = document.getElementById('filtro-busca').value.toLowerCase();
        const cbStatus = Array.from(document.querySelectorAll('.filtro-status-cb:checked')).map(cb => cb.value);
        const vendedor = document.getElementById('filtro-vendedor').value;
        const nuvem    = document.getElementById('filtro-nuvem').value;

        const filtrado = todosRegistros.filter(r => {
            const texto = `${r.FANTASIA} ${r.RAZAOSOCIAL} ${r.SERIAL} ${r.VENDEDOR} ${r.VENDEDOR2} ${r.SERVIDOR}`.toLowerCase();
            if (busca && !texto.includes(busca)) return false;
            if (cbStatus.length > 0 && !cbStatus.includes(r.STATUS_IMPLANTACAO)) return false;
            if (vendedor && r.VENDEDOR !== vendedor && r.VENDEDOR2 !== vendedor) return false;
            if (nuvem && r.NUVEM !== nuvem) return false;
            return true;
        });

        atualizarKPIs(filtrado);
        renderTabela(filtrado);
    }

    function popularFiltroVendedor(lista){
        const sel = document.getElementById('filtro-vendedor');
        sel.innerHTML = '<option value="">Todos os vendedores</option>';
        const nomes = new Set();
        lista.forEach(r => {
            if (r.VENDEDOR)  nomes.add(r.VENDEDOR.trim());
            if (r.VENDEDOR2) nomes.add(r.VENDEDOR2.trim());
        });
        [...nomes].sort().forEach(n => {
            const op = document.createElement('option');
            op.value = n; op.textContent = n;
            sel.appendChild(op);
        });
        if ([...nomes].includes('VINICIUS')) sel.value = 'VINICIUS';
    }

    // ── KPIs ───────────────────────────────────────────────────────────────────
    function atualizarKPIs(lista){
        document.getElementById('kpi-andamento').textContent = lista.filter(r=>r.STATUS_IMPLANTACAO==='ANDAMENTO' || r.STATUS_IMPLANTACAO==='VALIDACAO' || r.STATUS_SEM_INFORMACAO).length;
        document.getElementById('kpi-clienteok').textContent = lista.filter(r=>r.STATUS_IMPLANTACAO==='CLIENTE.OK').length;
        document.getElementById('kpi-aguardando').textContent= lista.filter(r=>r.STATUS_IMPLANTACAO==='AGUARD.CLI' || r.STATUS_IMPLANTACAO==='RISCO CANC').length;
        const totalLicencas = lista.reduce((total, cliente) => {
            const valor = Number(cliente.NUM_LICENCAS ?? obterNumeroLicencas(cliente));
            return total + (Number.isFinite(valor) ? valor : 0);
        }, 0);
        const licencasAtivas = lista.reduce((total, cliente) => {
            if (cliente.CONTINUIDADE_INTERROMPIDA) return total;
            const valor = Number(cliente.NUM_LICENCAS ?? obterNumeroLicencas(cliente));
            return total + (Number.isFinite(valor) ? valor : 0);
        }, 0);
        document.getElementById('kpi-licencas-ativas').textContent = licencasAtivas.toLocaleString('pt-BR');
        document.getElementById('kpi-total-licencas').textContent = totalLicencas.toLocaleString('pt-BR');
    }

    function criarMensagemWhatsappResolvidos(nomeCliente, chamados){
        const cliente = nomeCliente ? `"${nomeCliente.replace(/"/g,'\"')}"` : 'o cliente';
        const linhas = chamados.map(ch => {
            const descricao = String(ch.DESCRICAO || 'Sem descrição')
                .replace(/\r\n/g,'\n')
                .replace(/\r/g,'\n')
                .split('\n')
                .map(line => line.trim())
                .join(' ');
            return `📋 Chamado #${ch.ID}\r\n` +
                   `🏷️ Tipo: ${ch.TIPOACOMP || 'Não informado'}\r\n` +
                   `📝 Descrição: ${descricao}`;
        });
        return `Olá! Gostaria de informar os chamados que estão *RESOLVIDOS* para a empresa ${cliente}:\r\n\r\n` +
               linhas.join('\r\n\r\n') +
               `\r\n\r\nE para que receba essa atualização, *deslogue do sistema e logue novamente.*`;
    }

    function getFonteAtiva() {
        return localStorage.getItem('gp_monitoramento_fonte') || 'mesa';
    }

    function atualizarBotoesFonte(fonte) {
        const btnMesa = document.getElementById('btn-fonte-mesa');
        const btnGeral = document.getElementById('btn-fonte-geral');
        const subtitulo = document.getElementById('subtitulo-monitoramento');

        if (fonte === 'mesa') {
            if (btnMesa) btnMesa.className = 'btn btn-sm btn-primary fw-bold';
            if (btnGeral) btnGeral.className = 'btn btn-sm btn-outline-secondary fw-bold';
            if (subtitulo) {
                subtitulo.innerHTML = 'Leitura em tempo real de <strong>interno.gestaopro.srv.br/api/mesa?usuario=53&secoes=clientes</strong>';
            }
        } else {
            if (btnMesa) btnMesa.className = 'btn btn-sm btn-outline-secondary fw-bold';
            if (btnGeral) btnGeral.className = 'btn btn-sm btn-primary fw-bold';
            if (subtitulo) {
                subtitulo.innerHTML = 'Leitura em tempo real de <strong>interno.gestaopro.srv.br/api/implantacoes</strong>';
            }
        }
    }

    // ── carregar dados ─────────────────────────────────────────────────────────
    function carregarDados(forcar, somenteCache = false){
        const fonte = getFonteAtiva();
        atualizarBotoesFonte(fonte);

        document.getElementById('estado-carregando').classList.remove('d-none');
        document.getElementById('estado-erro').classList.add('d-none');
        document.getElementById('wrapper-tabela').classList.add('d-none');
        document.getElementById('ico-refresh').className = 'bi bi-arrow-clockwise';

        let pClientes, pChamados, pLicencas, pSituacao;

        if (fonte === 'mesa') {
            const urlMesa = 'api_gestaopro_bridge.php?endpoint=mesa&usuario=53&secoes=clientes,chamados' + (forcar ? '&forcar=1' : (somenteCache ? '&somente_cache=1' : ''));
            pClientes = fetch(urlMesa).then(r => r.json());
            const urlImplantacoes = forcar
                ? 'api_gestaopro_bridge.php?endpoint=implantacoes&forcar=1'
                : (somenteCache ? 'api_gestaopro_bridge.php?endpoint=implantacoes&somente_cache=1' : 'api_gestaopro_bridge.php?endpoint=implantacoes');
            pLicencas = fetch(urlImplantacoes)
                .then(r => r.json())
                .catch(() => null);
            pChamados = Promise.resolve({ sucesso: true, dados: { chamados: [] } });
            pSituacao = Promise.resolve(null);
        } else {
            const url = forcar
                ? 'api_gestaopro_bridge.php?forcar=1'
                : (somenteCache ? 'api_gestaopro_bridge.php?somente_cache=1' : 'api_gestaopro_bridge.php');
            const urlChamados = forcar
                ? 'api_gestaopro_bridge.php?endpoint=chamados&forcar=1'
                : (somenteCache ? 'api_gestaopro_bridge.php?endpoint=chamados&somente_cache=1' : 'api_gestaopro_bridge.php?endpoint=chamados');

            pClientes = fetch(url).then(r => r.json());
            pLicencas = Promise.resolve(null);
            const parametrosSituacao = new URLSearchParams({endpoint: 'mesa', usuario: '53', secoes: 'clientes'});
            if (forcar) parametrosSituacao.set('forcar', '1');
            if (somenteCache) parametrosSituacao.set('somente_cache', '1');
            pSituacao = fetch(`api_gestaopro_bridge.php?${parametrosSituacao.toString()}`)
                .then(r => r.json())
                .catch(() => null);
            pChamados = fetch(urlChamados)
                .then(r => r.json())
                .catch(err => ({ sucesso: false, erro: err.message || 'Falha de conexão' }));
        }

        Promise.all([pClientes, pChamados, pLicencas, pSituacao])
            .then(([resp, respChamados, respLicencas, respSituacao]) => {
                if (!resp.sucesso) throw new Error(resp.erro || 'Erro ao carregar clientes');

                let clientes = resp.dados.clientes || resp.dados || [];
                const dadosImplantacoes = respLicencas && respLicencas.sucesso ? respLicencas.dados : null;
                const registrosImplantacoes = Array.isArray(dadosImplantacoes)
                    ? dadosImplantacoes
                    : (Array.isArray(dadosImplantacoes?.clientes)
                        ? dadosImplantacoes.clientes
                        : (Array.isArray(dadosImplantacoes?.implantacoes) ? dadosImplantacoes.implantacoes : []));
                const licencasPorCliente = new Map();
                const implantacaoPorCliente = new Map();
                const clientesSituacao = fonte === 'mesa'
                    ? (Array.isArray(resp.dados?.clientes) ? resp.dados.clientes : [])
                    : (respSituacao && respSituacao.sucesso && Array.isArray(respSituacao.dados?.clientes) ? respSituacao.dados.clientes : []);
                const situacaoPorCliente = new Map();
                const situacaoPorSerial = new Map();
                const situacaoPorNome = new Map();
                const normalizarChaveCliente = valor => String(valor || '')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .toUpperCase();
                clientesSituacao.forEach(cliente => {
                    // A mesa e a lista de implantações podem expor IDs diferentes; indexa pelos identificadores disponíveis.
                    const idMesa = String(cliente.ID || cliente.ID_CLIENTE_API || cliente.ID_CLIENTE || '').trim();
                    if (idMesa) situacaoPorCliente.set(idMesa, cliente);
                    const serial = normalizarChaveCliente(cliente.SERIAL);
                    if (serial) situacaoPorSerial.set(serial, cliente);
                    [cliente.FANTASIA, cliente.RAZAOSOCIAL, cliente.NOME].forEach(nome => {
                        const chaveNome = normalizarChaveCliente(nome);
                        if (chaveNome) situacaoPorNome.set(chaveNome, cliente);
                    });
                });
                const flagAtiva = valor => ['T', '1', 'TRUE', 'S', 'SIM', 'Y', 'YES'].includes(String(valor ?? '').trim().toUpperCase());
                const calcularSituacaoCliente = (cliente, registroImplantacao, situacaoApi) => {
                    const fontes = [cliente, registroImplantacao, situacaoApi].filter(Boolean);
                    const continuidadeInterrompida = fontes.some(fonte => flagAtiva(
                        fonte.CONTINUIDADE_INTERROMPIDA
                        ?? fonte.CONTINUIDADE_INTERRUPPIDA
                        ?? fonte.CONTINUIDADEINTERRUPPIDA
                    ));
                    const financeiroAtrasado = fontes.some(fonte => flagAtiva(fonte.FINANCEIRO_ATRASO ?? fonte.FINANCEIRO_ATRASADO ?? fonte.FINANCEIROATRASO));
                    const situacaoTexto = fontes.map(fonte => fonte.SITUACAO_CLIENTE ?? fonte.SITUACAO ?? fonte.STATUS_CLIENTE)
                        .filter(valor => typeof valor === 'string' && valor.trim() !== '')
                        .join(' | ');
                    const situacoes = [];
                    if (continuidadeInterrompida || /continuidade\s+interrompida/i.test(situacaoTexto)) situacoes.push('Continuidade interrompida');
                    if (financeiroAtrasado || /financeiro\s+atrasado/i.test(situacaoTexto)) situacoes.push('Financeiro atrasado');
                    const situacaoNormalizada = situacaoTexto.toLocaleLowerCase('pt-BR');
                    if (!situacoes.length && situacaoNormalizada && !situacaoNormalizada.includes('normal')) situacoes.push(situacaoTexto);
                    if (!situacoes.length) situacoes.push('Normal');
                    return {
                        situacoes,
                        continuidadeInterrompida: situacoes.some(item => item.toLocaleLowerCase('pt-BR').includes('continuidade interrompida'))
                    };
                };
                const normalizarNomeCliente = nome => String(nome || '')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .toUpperCase();
                registrosImplantacoes.forEach(registro => {
                    const idCliente = String(registro.ID_CLIENTE || registro.ID || registro.ID_CLIENTE_API || '');
                    if (idCliente) implantacaoPorCliente.set(idCliente, registro);
                    const licencas = obterNumeroLicencas(registro);
                    if (idCliente && licencas > 0) licencasPorCliente.set(idCliente, licencas);
                    const nomeCliente = normalizarNomeCliente(registro.FANTASIA || registro.RAZAOSOCIAL);
                    if (nomeCliente && licencas > 0) licencasPorCliente.set(`nome:${nomeCliente}`, licencas);
                });
                clientes = clientes.map(c => {
                    // Na fonte mesa, ID é o ID Cliente API usado pela tela de uso_clientes.php.
                    const idApi = fonte === 'mesa'
                        ? (c.ID || c.ID_CLIENTE_API || c.ID_CLIENTE)
                        : (c.ID_CLIENTE_API || c.ID_CLIENTE || c.ID);
                    const st = (c.STATUS_IMPLANTACAO || '').trim().toUpperCase();
                    const registroImplantacao = implantacaoPorCliente.get(String(idApi)) || {};
                    const idChaves = [c.ID_CLIENTE_API, c.ID_CLIENTE, c.ID, idApi]
                        .map(valor => String(valor || '').trim())
                        .filter(Boolean);
                    const nomeClienteChave = normalizarChaveCliente(c.FANTASIA || c.RAZAOSOCIAL);
                    const serialCliente = normalizarChaveCliente(c.SERIAL);
                    const situacaoApi = (serialCliente ? situacaoPorSerial.get(serialCliente) : null)
                        || (nomeClienteChave ? situacaoPorNome.get(nomeClienteChave) : null)
                        || idChaves.map(id => situacaoPorCliente.get(id)).find(Boolean)
                        || {};
                    const nomeCliente = normalizarNomeCliente(c.FANTASIA || c.RAZAOSOCIAL);
                    const licencasApi = licencasPorCliente.get(String(idApi))
                        ?? licencasPorCliente.get(`nome:${nomeCliente}`)
                        ?? obterNumeroLicencas(c);
                    const situacaoCliente = calcularSituacaoCliente(c, registroImplantacao, situacaoApi);
                    return {
                        ...c,
                        ID_CLIENTE: idApi,
                        ID: c.ID || idApi,
                        FANTASIA: c.FANTASIA || c.RAZAOSOCIAL || '',
                        RAZAOSOCIAL: c.RAZAOSOCIAL || c.FANTASIA || '',
                        VENDEDOR: c.VENDEDOR || registroImplantacao.VENDEDOR || '',
                        VENDEDOR2: c.VENDEDOR2 || registroImplantacao.VENDEDOR2 || '',
                        SERVIDOR: c.SERVIDOR || '',
                        PLANO: c.PLANO || registroImplantacao.PLANO || '',
                        RECURSOS: c.RECURSOS || registroImplantacao.RECURSOS || '',
                        NUVEM: c.NUVEM || ((c.SERVIDOR && c.SERVIDOR.toUpperCase() !== 'LOCAL') ? 'T' : 'F'),
                        NUM_LICENCAS: licencasApi,
                        SITUACAO: situacaoCliente.situacoes,
                        CONTINUIDADE_INTERROMPIDA: situacaoCliente.continuidadeInterrompida,
                        STATUS_SEM_INFORMACAO: !st || st === '-' || st === '—',
                        STATUS_IMPLANTACAO: st || 'OUTROS',
                    };
                });
                todosRegistros = clientes;

                window.chamadosValidos = {};
                window.chamadosByCliente = {};

                const chamadosList = (fonte === 'mesa' && resp.dados && Array.isArray(resp.dados.chamados))
                    ? resp.dados.chamados
                    : ((respChamados && respChamados.sucesso && respChamados.dados) ? (respChamados.dados.chamados || respChamados.dados || []) : []);

                chamadosList.forEach(ch => {
                    if (!window.chamadosByCliente[ch.ID_CLIENTE]) {
                        window.chamadosByCliente[ch.ID_CLIENTE] = [];
                    }
                    window.chamadosByCliente[ch.ID_CLIENTE].push(ch);
                    if (CHAMADOS_STATUS_WHATSAPP.includes(ch.CHAMADO_STATUS)) {
                        window.chamadosValidos[ch.ID_CLIENTE] = true;
                    }
                });

                clientes.forEach(c => {
                    const chamadosDoCliente = window.chamadosByCliente[c.ID_CLIENTE] || [];
                    const tipos = [...new Set(chamadosDoCliente.map(ch => (ch.TIPOACOMP || '').trim()).filter(Boolean))];
                    c.TIPOACOMP = tipos.join(' / ');
                });

                popularFiltroVendedor(clientes);
                aplicarFiltros();

                const origemBadge = document.getElementById('badge-origem');
                origemBadge.textContent = resp.origem === 'cache' ? '⚡ Cache' : '🌐 API';
                origemBadge.style.background = resp.origem === 'cache' ? 'var(--success-light)' : 'var(--primary-light)';
                origemBadge.style.color = resp.origem === 'cache' ? 'var(--success)' : 'var(--primary)';
                document.getElementById('badge-atualizacao').textContent = 'Atualizado: ' + (resp.gerado_em || '—');

                document.getElementById('estado-carregando').classList.add('d-none');
                document.getElementById('wrapper-tabela').classList.remove('d-none');
            })
            .catch(err => {
                document.getElementById('estado-carregando').classList.add('d-none');
                document.getElementById('estado-erro').classList.remove('d-none');
                let msg = err.message;
                if (fonte === 'implantacoes') {
                    msg += ' <br><br><button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="alternarParaMesaMonitoramento()"><i class="bi bi-kanban me-1"></i> Carregar Clientes da Mesa (#53)</button>';
                }
                document.getElementById('msg-erro').innerHTML = msg;
            })
            .finally(() => {
                document.getElementById('ico-refresh').className = 'bi bi-arrow-clockwise';
                document.getElementById('btn-refresh').disabled = false;
            });
    }

    window.alternarParaMesaMonitoramento = function() {
        localStorage.setItem('gp_monitoramento_fonte', 'mesa');
        carregarDados(false);
    };

    // ── eventos ────────────────────────────────────────────────────────────────
    const btnMesa = document.getElementById('btn-fonte-mesa');
    if (btnMesa) {
        btnMesa.addEventListener('click', function(){
            localStorage.setItem('gp_monitoramento_fonte', 'mesa');
            carregarDados(false);
        });
    }

    const btnGeral = document.getElementById('btn-fonte-geral');
    if (btnGeral) {
        btnGeral.addEventListener('click', function(){
            localStorage.setItem('gp_monitoramento_fonte', 'implantacoes');
            carregarDados(false);
        });
    }
    document.getElementById('btn-refresh').addEventListener('click', function(){
        this.disabled = true;
        document.getElementById('ico-refresh').className = 'bi bi-arrow-clockwise spin';
        carregarDados(true);
    });

    ['filtro-busca','filtro-vendedor','filtro-nuvem'].forEach(id => {
        document.getElementById(id).addEventListener('input', aplicarFiltros);
        document.getElementById(id).addEventListener('change', aplicarFiltros);
    });

    function atualizarLabelStatus() {
        const selecionados = Array.from(document.querySelectorAll('.filtro-status-cb:checked'));
        const btnLabel = document.getElementById('filtro-status-label');
        if (selecionados.length === 0) {
            btnLabel.textContent = 'Todos os status';
        } else if (selecionados.length === 1) {
            btnLabel.textContent = selecionados[0].nextElementSibling.textContent;
        } else {
            btnLabel.textContent = selecionados.length + ' status selecionados';
        }
    }

    document.querySelectorAll('.filtro-status-cb').forEach(cb => {
        cb.addEventListener('change', function() {
            atualizarLabelStatus();
            aplicarFiltros();
        });
    });

    // Inicializar o label com base nos checkboxes "checked" no HTML
    atualizarLabelStatus();

    // Impede que o dropdown feche ao clicar nas opções de checkbox
    document.getElementById('filtro-status-menu').addEventListener('click', function (e) {
        e.stopPropagation();
    });

    document.querySelectorAll('.sortable').forEach(th => {
        th.addEventListener('click', function(){
            const col = this.dataset.col;
            if (sortCol === col) sortAsc = !sortAsc;
            else { sortCol = col; sortAsc = true; }
            document.querySelectorAll('.sortable i').forEach(i=>i.className='bi bi-chevron-expand ms-1');
            this.querySelector('i').className = `bi bi-chevron-${sortAsc?'up':'down'} ms-1`;
            aplicarFiltros();
        });
    });

    document.addEventListener('click', async function(event){
        const usoBtn = event.target.closest('.btn-uso-cliente-gp');
        if (usoBtn) {
            event.preventDefault();
            const modalEl = document.getElementById('modalUsoClienteGP');
            const body = document.getElementById('modalUsoClienteGPBody');
            const status = document.getElementById('modalUsoClienteGPStatus');
            document.getElementById('modalUsoClienteGPTitulo').textContent = `Uso \u2014 ${usoBtn.dataset.cliente || 'Cliente'}`;
            status.textContent = 'Consultando os \u00faltimos 30 dias...';
            body.innerHTML = '<div class="gp-usage-state"><span class="spinner-border text-primary"></span><div>Consultando os dados mais recentes do cliente...</div></div>';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            const textoOriginal = usoBtn.innerHTML;
            usoBtn.disabled = true;
            usoBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
            try {
                const url = `api_gestaopro_bridge.php?endpoint=uso&id_cliente_api=${encodeURIComponent(usoBtn.dataset.idClienteApi)}&dias=30&forcar=1&apenas_mesa=1`;
                const response = await fetch(url, {headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
                const json = await response.json();
                if (!response.ok || !json.sucesso) throw new Error(json.erro || 'Falha ao carregar o uso do cliente.');
                const data = json.dados || {};
                const summary = data.resumo || {};
                const users = Array.isArray(data.usuarios) ? data.usuarios : [];
                const modules = Array.isArray(data.modulos) ? data.modulos : [];
                const daily = Array.isArray(data.diario) ? data.diario : [];
                const latestCandidates = [summary.ULTIMO, data.utilizacao_mesa?.ultimoLogin, data.utilizacao_mesa?.ULTIMO_LOGIN];
                users.forEach(user => latestCandidates.push(user?.ULTIMO, user?.ultimo, user?.ultimoAcesso));
                const latest = latestCandidates.map(value => value ? new Date(value) : null).filter(value => value && !Number.isNaN(value.getTime())).sort((a,b)=>b-a)[0];
                const latestLabel = latest ? new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short'}).format(latest) : 'Sem acesso registrado';
                const escUso = value => escapeHtml(String(value ?? '-'));
                const countLabel = value => value === null || value === undefined || value === '' ? '-' : Number(value).toLocaleString('pt-BR');
                const cards = [['\u00daltimo acesso',latestLabel,'bi-clock-history'],['Logins',countLabel(summary.LOGINS),'bi-box-arrow-in-right'],['Usu\u00e1rios',countLabel(summary.USUARIOS ?? (users.length || null)),'bi-people']];
                const utilizationRecord = data.utilizacao_mesa && typeof data.utilizacao_mesa === 'object' ? data.utilizacao_mesa : {};
                const formatDateValue = value => {
                    if (value === null || value === undefined || value === '') return '-';
                    const text = String(value).trim();
                    const brazilianDate = text.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/);
                    let date;
                    if (brazilianDate) {
                        date = new Date(Number(brazilianDate[3]), Number(brazilianDate[2])-1, Number(brazilianDate[1]), Number(brazilianDate[4]||0), Number(brazilianDate[5]||0), Number(brazilianDate[6]||0));
                    } else {
                        date = new Date(text);
                    }
                    return Number.isNaN(date.getTime()) ? text : new Intl.DateTimeFormat('pt-BR', /\d{1,2}:\d{2}/.test(text) ? {dateStyle:'short',timeStyle:'short'} : {dateStyle:'short'}).format(date);
                };
                const renderUsageGroup = (key,title,labels,icon) => {
                    const metrics = utilizationRecord[key];
                    if (!metrics || typeof metrics !== 'object' || Array.isArray(metrics)) return '';
                    const cardsHtml = Object.entries(metrics).map(([metric,value]) => `<article class="gp-usage-card"><span class="gp-usage-card-icon"><i class="bi ${icon}"></i></span><span class="gp-usage-card-copy"><small class="gp-usage-card-label">${escUso(labels[metric] || metric)}</small><strong class="gp-usage-card-value">${escUso(key === 'mes' ? countLabel(value) : formatDateValue(value))}</strong></span></article>`).join('');
                    return cardsHtml ? `<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi ${icon}"></i></span><h6 class="gp-usage-panel-title">${title}</h6></div><div class="gp-usage-metrics">${cardsHtml}</div></section>` : '';
                };
                const lastUsage = renderUsageGroup('ultimas','\u00daltimas movimenta\u00e7\u00f5es',{clientes:'Clientes',fornecedores:'Fornecedores',nfs:'Notas fiscais',orcamentos:'Or\u00e7amentos',pagar:'Contas a pagar',pedidos:'Pedidos',produtos:'Produtos',receber:'Contas a receber'},'bi-clock-history');
                const monthUsage = renderUsageGroup('mes','Resumo do m\u00eas',{financeiro:'Financeiro',nfs:'Notas fiscais',orcamentos:'Or\u00e7amentos',pedidos:'Pedidos'},'bi-calendar-month');
                const moduleRows = modules.map(item=>`<tr><td>${escUso(item.APP||item.MODULO||item.modulo)}</td><td>${escUso(item.PAGEVIEWS||0)}</td><td>${escUso(item.ULTIMO||item.ultimoAcesso)}</td></tr>`).join('');
                const userRows = users.map(item=>`<tr><td>${escUso(item.USUARIO||item.LOGIN||item.NOME||item.usuario)}</td><td>${escUso(item.PAGEVIEWS||0)}</td><td>${escUso(item.LOGINS||0)}</td><td>${escUso(item.ULTIMO||item.ultimoAcesso)}</td></tr>`).join('');
                const dailyRows = daily.slice(-14).map(item=>`<tr><td>${escUso(item.DATA||item.data||item.DIA)}</td><td>${escUso(item.PAGEVIEWS||0)}</td><td>${escUso(item.LOGINS||0)}</td></tr>`).join('');
                const moduleSection = moduleRows ? `<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi bi-grid-3x3-gap"></i></span><h6 class="gp-usage-panel-title">Uso por m\u00f3dulo</h6></div><div class="gp-usage-table-wrap"><table class="table gp-usage-table"><thead><tr><th>M\u00f3dulo</th><th>Pageviews</th><th>\u00daltimo acesso</th></tr></thead><tbody>${moduleRows}</tbody></table></div></section>` : '';
                const userSection = userRows ? `<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi bi-people"></i></span><h6 class="gp-usage-panel-title">Usu\u00e1rios</h6></div><div class="gp-usage-table-wrap"><table class="table gp-usage-table"><thead><tr><th>Usu\u00e1rio</th><th>Pageviews</th><th>Logins</th><th>\u00daltimo acesso</th></tr></thead><tbody>${userRows}</tbody></table></div></section>` : '';
                const dailySection = dailyRows ? `<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi bi-calendar3"></i></span><h6 class="gp-usage-panel-title">Atividade di\u00e1ria</h6><span class="gp-usage-panel-note">At\u00e9 14 dias recentes</span></div><div class="gp-usage-table-wrap"><table class="table gp-usage-table"><thead><tr><th>Data</th><th>Pageviews</th><th>Logins</th></tr></thead><tbody>${dailyRows}</tbody></table></div></section>` : '';
                body.innerHTML = `<div class="gp-usage-toolbar"><div><span class="gp-usage-section-kicker">Resumo do cliente</span><h6 class="gp-usage-section-title">Atividade e utiliza\u00e7\u00e3o</h6></div><span class="gp-usage-period"><i class="bi bi-calendar3"></i> \u00daltimos 30 dias</span></div>
                    <div class="gp-usage-kpis">${cards.map(([label,value,icon])=>`<article class="gp-usage-card"><span class="gp-usage-card-icon"><i class="bi ${icon}"></i></span><span class="gp-usage-card-copy"><small class="gp-usage-card-label">${escUso(label)}</small><strong class="gp-usage-card-value">${escUso(value)}</strong></span></article>`).join('')}</div>
                    ${lastUsage}${monthUsage}${moduleSection}${userSection}${dailySection}
                    <details class="gp-usage-raw"><summary><i class="bi bi-braces me-1"></i> Ver resposta completa da API</summary><pre>${escUso(JSON.stringify(data,null,2))}</pre></details>`;
                status.textContent = `ID API ${usoBtn.dataset.idClienteApi} \u00b7 Atualizado ${json.gerado_em || 'agora'}`;
            } catch (error) {
                status.textContent = 'Falha ao consultar a API';
                body.innerHTML = `<div class="gp-usage-state is-error"><span class="gp-usage-state-icon"><i class="bi bi-exclamation-triangle"></i></span><strong>N\u00e3o foi poss\u00edvel carregar o uso</strong><span>${escapeHtml(error.message || 'Tente novamente em instantes.')}</span></div>`;
            } finally {
                usoBtn.disabled = false;
                usoBtn.innerHTML = textoOriginal;
            }
            return;
        }
        const atualizarBtn = event.target.closest('.btn-atualizar-cliente-gp');
        if (atualizarBtn) {
            event.preventDefault();
            let dadosLista = {};
            try { dadosLista = JSON.parse(atualizarBtn.dataset.dados || '{}'); }
            catch (error) { alert('Não foi possível ler os dados da API para atualização.'); return; }
            const idApi = (atualizarBtn.dataset.idClienteApi || '').trim();
            if (!idApi || !confirm(`Atualizar o cadastro local de ${dadosLista.fantasia || 'este cliente'} com os dados mais recentes da API GestãoPro?`)) return;

            const textoOriginal = atualizarBtn.innerHTML;
            atualizarBtn.disabled = true;
            atualizarBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Consultando API';
            try {
                const parametros = new URLSearchParams({endpoint: 'cliente_atualizacao', id_cliente_api: idApi});
                const respostaApi = await fetch(`api_gestaopro_bridge.php?${parametros.toString()}`, {
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    cache: 'no-store'
                });
                const resultadoApi = await respostaApi.json();
                if (!respostaApi.ok || !resultadoApi.sucesso || !resultadoApi.dados) {
                    throw new Error(resultadoApi.erro || 'Não foi possível atualizar os dados na API.');
                }

                const detalhes = resultadoApi.dados;
                const implantacao = detalhes.implantacao || {};
                const licencasResumo = implantacao.NUM_LICENCAS;
                const fonteLicencas = implantacao.NUMLIC != null || implantacao.NUMLIC_GPT != null
                    ? implantacao
                    : detalhes;
                const licencasNumericas = licencasResumo != null && licencasResumo !== ''
                    ? Number(licencasResumo)
                    : Number(fonteLicencas.NUMLIC ?? 0) + Number(fonteLicencas.NUMLIC_GPT ?? 0);
                const enderecoPrincipal = Array.isArray(detalhes.enderecos)
                    ? (detalhes.enderecos.find(endereco => /padr[aã]o/i.test(String(endereco.TIPO_END || ''))) || detalhes.enderecos[0])
                    : null;
                const dadosAtualizados = {
                    fantasia: detalhes.FANTASIA || detalhes.RAZAOSOCIAL || '',
                    vendedor: detalhes.VENDEDOR || detalhes.IMPLANTADOR || implantacao.VENDEDOR || '',
                    servidor: detalhes.SERVIDOR || implantacao.SERVIDOR || '',
                    num_licencas: Number.isFinite(licencasNumericas) && licencasNumericas >= 0
                        ? Math.floor(licencasNumericas)
                        : dadosLista.num_licencas,
                    plano: detalhes.PLANO || implantacao.PLANO || '',
                    serial: detalhes.SERIAL || implantacao.SERIAL || '',
                    cnpj: detalhes.CNPJ || detalhes.CNPJ_CPF || implantacao.CNPJ || '',
                    uf: detalhes.UF || detalhes.uf || enderecoPrincipal?.ESTADO || implantacao.UF || '',
                    data_inicio: detalhes.DATA_INICIO || detalhes.DATACAD || implantacao.DATA_INICIO || '',
                    recursos: detalhes.RECURSOS || implantacao.RECURSOS || ''
                };

                atualizarBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Salvando';
                const response = await fetch('api_atualizar_cliente_gestaopro.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    body: JSON.stringify({id_cliente_api: idApi, dados: dadosAtualizados})
                });
                const resultado = await response.json();
                if (!response.ok || !resultado.sucesso) throw new Error(resultado.erro || 'Falha ao atualizar o cadastro.');
                alert(resultado.mensagem || 'Cadastro local atualizado com sucesso.');
                window.location.reload();
            } catch (error) {
                alert(error.message || 'Falha ao atualizar o cadastro local.');
                atualizarBtn.disabled = false;
                atualizarBtn.innerHTML = textoOriginal;
            }
            return;
        }

        const btn = event.target.closest('.copy-chamados-whatsapp');
        if (btn) {
            const msg = btn.dataset.message;
            if (msg) {
                copiarTextoAreaTransferencia(msg, 'Mensagem copiada e arquivo TXT gerado com sucesso!');
                
                const clienteNome = btn.dataset.cliente ? btn.dataset.cliente.replace(/[^a-z0-9]/gi, '_').toLowerCase() : 'cliente';
                const blob = new Blob([msg], { type: 'text/plain;charset=utf-8' });
                const urlObj = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = urlObj;
                a.download = `chamados_${clienteNome}.txt`;
                document.body.appendChild(a);
                a.click();
                setTimeout(() => {
                    document.body.removeChild(a);
                    window.URL.revokeObjectURL(urlObj);
                }, 100);
            }
            return;
        }

        const cadastrarBtn = event.target.closest('.btn-cadastrar-gp');
        if (cadastrarBtn) {
            event.preventDefault();
            abrirModalCadastroCliente(
                cadastrarBtn.dataset.nome,
                cadastrarBtn.dataset.vendedor,
                cadastrarBtn.dataset.servidor,
                cadastrarBtn.dataset.idClienteApi,
                cadastrarBtn.dataset.dataInicio,
                cadastrarBtn.dataset.licencas,
                cadastrarBtn.dataset.plano,
                cadastrarBtn.dataset.recursos,
                cadastrarBtn.dataset.serial,
                cadastrarBtn.dataset.cnpj,
                cadastrarBtn.dataset.uf
            );
            return;
        }
    });

    // Init: mantém a última leitura da API em tela até que o usuário force a atualização manual.
    carregarDados(false, true);
})();
</script>

<style>
@keyframes spin { to { transform:rotate(360deg); } }
.spin { animation:spin .7s linear infinite; display:inline-block; }
</style>

<!-- Modal Cadastro de Cliente (GestãoPro) -->
<div class="modal fade" id="modalCadastroClienteGP" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="clientes.php" class="modal-content border-0 shadow-lg" id="formCadastroClienteGP" style="border-radius: 24px; overflow: hidden;">
            <input type="hidden" name="redirect_to" value="monitoramento_gestaopro.php">
            <input type="hidden" name="abrir_ficha_contato" id="cadastroAbrirFichaContato" value="1">
            <input type="hidden" name="contatos_api_json" id="cadastroContatosApiJson" value="[]">
            <div class="modal-header p-4 border-0" style="background: linear-gradient(135deg, #16a34a, #22c55e);">
                <div>
                    <h5 class="modal-title fw-bold text-white d-flex align-items-center gap-2">
                        <i class="bi bi-person-plus fs-4"></i> Cadastrar Cliente
                    </h5>
                    <p class="mb-0 text-white opacity-75 small">Cliente novo na API</p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Nome Fantasia / Empresa</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-building text-success"></i></span>
                        <input type="text" name="fantasia" id="cadastroNomeFantasia" class="form-control border-start-0 ps-0" required placeholder="Ex: V.M MATÉRIAS DE LIMPEZA">
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">Vendedor</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-person-badge text-success"></i></span>
                            <input type="text" name="vendedor" id="cadastroVendedor" class="form-control border-start-0 ps-0" placeholder="Nome do vendedor">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">Servidor</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-server text-success"></i></span>
                            <input type="text" name="servidor" id="cadastroServidor" class="form-control border-start-0 ps-0" placeholder="Ex: LOCAL / NUVEM">
                        </div>
                    </div>
                </div>
                <div class="row g-3 mt-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">Data de Início</label>
                        <input type="date" name="data_inicio" id="cadastroDataInicio" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">Nº de Licenças</label>
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-key text-success"></i></span>
                            <input type="number" name="num_licencas" id="cadastroNumLicencas" class="form-control border-start-0 ps-0" placeholder="0">
                        </div>
                    </div>
                </div>
                <div class="mb-3 mt-3">
                    <label class="form-label small fw-bold text-muted">Plano</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-box-seam text-success"></i></span>
                        <input type="text" name="plano" id="cadastroPlano" class="form-control border-start-0 ps-0" placeholder="Plano do cliente">
                    </div>
                </div>
                <div class="mb-3 mt-3">
                    <div class="dashboard-section p-3 border rounded-3">
                        <label class="form-label small fw-bold text-muted mb-2">Recursos Utilizados</label>
                        <div class="bg-white">
                            <?php
                            $lista_recursos_cadastro_gp = ['GESTAO27', 'GESTAOGPT', 'ASSISTÊNCIAPRO', 'PRODUÇÃO/OS', 'PDV'];
                            foreach ($lista_recursos_cadastro_gp as $recurso):
                                $recursoId = 'cadastro_recurso_' . md5($recurso);
                            ?>
                                <div class="form-check mb-1">
                                    <input class="form-check-input cadastro-recurso-checkbox" type="checkbox" name="recursos[]" value="<?= htmlspecialchars($recurso, ENT_QUOTES, 'UTF-8') ?>" id="<?= $recursoId ?>">
                                    <label class="form-check-label small" for="<?= $recursoId ?>"><?= htmlspecialchars($recurso, ENT_QUOTES, 'UTF-8') ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="mb-3 mt-3">
                    <label class="form-label small fw-bold text-muted">SERIAL</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-upc-scan text-success"></i></span>
                        <input type="text" name="serial" id="cadastroSerial" class="form-control border-start-0 ps-0" placeholder="Ex: GP-00001">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">CNPJ</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-card-text text-success"></i></span>
                        <input type="text" name="cnpj" id="cadastroCnpj" class="form-control border-start-0 ps-0" placeholder="CNPJ do cliente">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">UF</label>
                    <select name="uf" id="cadastroUf" class="form-select" required>
                        <option value="">Selecione a UF</option>
                        <?php foreach (listarUfsBrasil() as $sigla => $estado): ?>
                            <option value="<?= $sigla ?>"><?= $sigla ?> - <?= htmlspecialchars($estado, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="alert alert-info py-2 px-3 small border-0 rounded-3" id="cadastroResumoContatosApi" role="status">
                    Consultando os dados detalhados do cliente na API...
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">ID Cliente API (GestãoPro)</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-braces-asterisk text-success"></i></span>
                        <input type="number" name="id_cliente_api" id="cadastroIdClienteApi" class="form-control border-start-0 ps-0" placeholder="Ex: 6547" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Link do Cadastro</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-link-45deg text-success"></i></span>
                        <input type="text" name="anexo" id="cadastroLinkCadastro" class="form-control border-start-0 ps-0" placeholder="Ex: https://interno.gestaopro.srv.br/clientes/7618" required>
                    </div>
                </div>
                <!-- campo oculto para link do Drive → salvo em Link Vídeos Passo a Passo -->
                <input type="hidden" name="link_videos" id="cadastroLinkDrive">
                <!-- Alerta de status da criação da pasta -->
                <div id="alertDriveCadastro" class="alert d-none py-2 px-3 small border-0 rounded-3" role="alert"></div>
            </div>
            <div class="modal-footer border-0 p-4">
                <button type="button" class="btn btn-link text-muted fw-bold text-decoration-none me-auto" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" id="btnSubmitCadastroGP" class="btn btn-success px-5 fw-bold" style="border-radius: 12px; height: 46px;">
                    <i class="bi bi-check-lg me-2"></i> Cadastrar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Novo Agendamento (GestãoPro) -->
<div class="modal fade" id="modalAgendamentoGP" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="salvar_treinamento.php" class="modal-content border-0 shadow-lg" style="border-radius: 24px; overflow: hidden;">
            <input type="hidden" name="id_cliente" id="gp_id_cliente">
            <input type="hidden" name="redirect_to" value="monitoramento_gestaopro.php">
            <div class="modal-header p-4 border-0" style="background: linear-gradient(135deg, #7c3aed, #4361ee);">
                <div>
                    <h5 class="modal-title fw-bold text-white d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-plus fs-4"></i> Agendar Treinamento
                    </h5>
                    <p class="mb-0 text-white opacity-75 small" id="gp_cliente_label">Cliente</p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Cliente</label>
                    <div class="input-group">
                        <span class="input-group-text" style="background:rgba(124,58,237,0.1); border-color:rgba(124,58,237,0.3);"><i class="bi bi-building" style="color:#7c3aed"></i></span>
                        <input type="text" class="form-control fw-bold" id="gp_cliente_display" readonly
                               style="background:rgba(124,58,237,0.05); border-color:rgba(124,58,237,0.3); cursor:default;">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Contato / Interlocutor</label>
                    <input type="text" name="nome_contato" id="gp_nome_contato" class="form-control" placeholder="Digite o nome do contato..." required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Módulo / Tema</label>
                    <select name="tema" id="gp_tema" class="form-select" required>
                        <option value="INSTALAÇÃO SISTEMA">INSTALAÇÃO SISTEMA</option>
                        <option value="CADASTROS/ESTOQUE">CADASTROS/ESTOQUE</option>
                        <option value="VENDAS">VENDAS</option>
                        <option value="COMPRAS">COMPRAS</option>
                        <option value="FATURAMENTO/NF">FATURAMENTO/NF</option>
                        <option value="FINANCEIRO/CAIXA">FINANCEIRO/CAIXA</option>
                        <option value="PRODUÇÃO/OS">PRODUÇÃO/OS</option>
                        <option value="RELATÓRIOS">RELATÓRIOS</option>
                        <option value="ATENDIMENTOS">ATENDIMENTOS</option>
                        <option value="DUVIDAS">DUVIDAS</option>
                    </select>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-7">
                        <label class="form-label small fw-bold text-muted">Data e Horário</label>
                        <input type="datetime-local" name="data_treinamento" id="gp_data_treinamento" class="form-control" required>
                    </div>
                    <div class="col-5">
                        <label class="form-label small fw-bold text-muted">Status</label>
                        <select name="status" id="gp_status" class="form-select">
                            <option value="PENDENTE">PENDENTE</option>
                            <option value="AGENDADO">AGENDADO</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 p-4">
                <button type="button" class="btn btn-link text-muted fw-bold text-decoration-none me-auto" data-bs-dismiss="modal">Cancelar</button>                
            </div>
        </form>
    </div>
</div>

<script>

let solicitacaoDetalhesCadastro = 0;

function normalizarPlanoCadastroGP(valorPlano) {
    const texto = String(valorPlano || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
    if (/(GEST(?:AO|ÃO)\s*GPT|GEST\s*GPT|GPT)/.test(texto)) {
        return 'GestãoGPT';
    }
    return String(valorPlano || '').trim();
}

function preencherRecursosCadastroGP(valorRecursos) {
    const texto = String(valorRecursos || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
    const correspondencias = {
        'GESTAO27': ['GESTAO27', 'GESTAO 27'],
        'GESTAOGPT': ['GPT'],
        'ASSISTÊNCIAPRO': ['ASSISTENCIA', 'ASSISTÊNCIAPRO'],
        'PRODUÇÃO/OS': ['PRODUCAO', 'PRODUÇÃO', ' OS'],
        'PDV': ['PDV']
    };

    document.querySelectorAll('.cadastro-recurso-checkbox').forEach(cb => {
        const recurso = cb.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
        cb.checked = (correspondencias[cb.value] || [recurso]).some(valor => texto.includes(valor));
    });
}

async function abrirModalCadastroCliente(nome, vendedor, servidor, idClienteApi, dataInicio, numLicencas, plano, recursos, serial, cnpj, uf) {
    const idSolicitacao = ++solicitacaoDetalhesCadastro;
    const idApi = idClienteApi ? String(idClienteApi).trim() : '';
    const linkCadastro = idApi ? `https://interno.gestaopro.srv.br/clientes/${idApi}` : '';

    document.getElementById('cadastroNomeFantasia').value = nome || '';
    document.getElementById('cadastroVendedor').value = vendedor || '';
    document.getElementById('cadastroServidor').value = servidor || '';
    document.getElementById('cadastroDataInicio').value = dataInicio || new Date().toISOString().slice(0, 10);
    document.getElementById('cadastroNumLicencas').value = numLicencas ? Number(numLicencas) : 0;
    document.getElementById('cadastroPlano').value = normalizarPlanoCadastroGP(plano);
    preencherRecursosCadastroGP(recursos);
    document.getElementById('cadastroIdClienteApi').value = idApi;
    document.getElementById('cadastroLinkCadastro').value = linkCadastro;
    document.getElementById('cadastroSerial').value = serial || '';
    document.getElementById('cadastroCnpj').value = cnpj || '';
    document.getElementById('cadastroUf').value = uf || '';
    document.getElementById('cadastroLinkDrive').value = '';
    document.getElementById('cadastroContatosApiJson').value = '[]';
    document.getElementById('cadastroAbrirFichaContato').value = '1';
    const resumoContatos = document.getElementById('cadastroResumoContatosApi');
    const botaoSalvar = document.getElementById('btnSubmitCadastroGP');
    resumoContatos.className = 'alert alert-info py-2 px-3 small border-0 rounded-3';
    resumoContatos.textContent = 'Consultando os dados detalhados do cliente na API...';
    botaoSalvar.disabled = true;
    botaoSalvar.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Consultando API...';
    // Limpa alerta
    const alerta = document.getElementById('alertDriveCadastro');
    alerta.className = 'alert d-none py-2 px-3 small border-0 rounded-3';
    alerta.textContent = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalCadastroClienteGP')).show();

    try {
        if (!/^\d+$/.test(idApi)) throw new Error('ID do cliente da API inválido.');
        const response = await fetch(`api_gestaopro_bridge.php?endpoint=cliente_detalhes&id_cliente_api=${encodeURIComponent(idApi)}&forcar=1`, {
            headers: {'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest'}
        });
        const resultado = await response.json();
        if (!response.ok || !resultado.sucesso || !resultado.dados) {
            throw new Error(resultado.erro || 'Não foi possível carregar os detalhes do cliente.');
        }
        if (idSolicitacao !== solicitacaoDetalhesCadastro) return;

        const detalhes = resultado.dados;
        document.getElementById('cadastroNomeFantasia').value = detalhes.FANTASIA || detalhes.RAZAOSOCIAL || nome || '';
        document.getElementById('cadastroVendedor').value = detalhes.VENDEDOR || vendedor || '';
        document.getElementById('cadastroServidor').value = detalhes.SERVIDOR || servidor || '';
        document.getElementById('cadastroDataInicio').value = String(detalhes.DATA_INICIO || detalhes.DATACAD || dataInicio || new Date().toISOString()).slice(0, 10);
        const licencasDetalhe = detalhes.NUM_LICENCAS ?? detalhes.NUM_LICENCIAS ?? detalhes.LICENCAS;
        const licencasFonte = licencasDetalhe !== null && licencasDetalhe !== undefined && String(licencasDetalhe).trim() !== ''
            ? licencasDetalhe
            : (numLicencas !== null && numLicencas !== undefined && String(numLicencas).trim() !== ''
                ? numLicencas
                : obterNumeroLicencas(detalhes));
        const totalLicencas = Number(licencasFonte);
        document.getElementById('cadastroNumLicencas').value = Number.isFinite(totalLicencas) ? totalLicencas : 0;
        document.getElementById('cadastroPlano').value = normalizarPlanoCadastroGP(detalhes.PLANO || plano);
        preencherRecursosCadastroGP(detalhes.RECURSOS || recursos || detalhes.PLANO || plano || '');
        document.getElementById('cadastroSerial').value = detalhes.SERIAL || serial || '';
        document.getElementById('cadastroCnpj').value = detalhes.CNPJ || cnpj || '';
        document.getElementById('cadastroUf').value = detalhes.UF || detalhes.uf || uf || '';

        const contatosApi = Array.isArray(detalhes.contatos)
            ? detalhes.contatos.filter(contato => contato && String(contato.CONTATO || '').trim() !== '')
            : [];
        document.getElementById('cadastroContatosApiJson').value = JSON.stringify(contatosApi);
        document.getElementById('cadastroAbrirFichaContato').value = contatosApi.length ? '0' : '1';
        resumoContatos.className = contatosApi.length
            ? 'alert alert-success py-2 px-3 small border-0 rounded-3'
            : 'alert alert-warning py-2 px-3 small border-0 rounded-3';
        resumoContatos.textContent = contatosApi.length
            ? `${contatosApi.length} contato(s) da API será(ão) cadastrado(s): ${contatosApi.map(contato => [contato.CONTATO, contato.EMAIL, [contato.DDD, contato.TELEFONE].filter(Boolean).join(' ')].filter(Boolean).join(' · ')).join('; ')}`
            : 'A API não retornou contatos. Após cadastrar o cliente, será aberta a tela para incluir um contato manualmente.';
        botaoSalvar.innerHTML = `<i class="bi bi-check-lg me-2"></i>${contatosApi.length ? 'Cadastrar Cliente e Contato(s)' : 'Cadastrar Cliente'}`;
    } catch (erro) {
        if (idSolicitacao !== solicitacaoDetalhesCadastro) return;
        resumoContatos.className = 'alert alert-warning py-2 px-3 small border-0 rounded-3';
        resumoContatos.textContent = `Não foi possível carregar os detalhes da API (${erro.message}). Os dados da listagem poderão ser usados e o contato poderá ser cadastrado depois.`;
        botaoSalvar.innerHTML = '<i class="bi bi-check-lg me-2"></i>Cadastrar Cliente';
    } finally {
        if (idSolicitacao === solicitacaoDetalhesCadastro) botaoSalvar.disabled = false;
    }
}

const cadastroIdClienteApiInput = document.getElementById('cadastroIdClienteApi');
if (cadastroIdClienteApiInput) {
    cadastroIdClienteApiInput.addEventListener('input', function () {
        const idApi = this.value.trim();
        const linkInput = document.getElementById('cadastroLinkCadastro');
        if (linkInput) {
            linkInput.value = idApi ? `https://interno.gestaopro.srv.br/clientes/${idApi}` : '';
        }
    });
}

// ── Intercepta o submit do modal para criar pasta no Drive antes de cadastrar ──
const formCadastroGP = document.getElementById('formCadastroClienteGP');
if (formCadastroGP) {
    formCadastroGP.addEventListener('submit', async function(e) {
        const serial = document.getElementById('cadastroSerial').value.trim();
        // Se não tiver serial, envia direto sem criar pasta
        if (!serial) { return; }

        e.preventDefault();
        const btn = document.getElementById('btnSubmitCadastroGP');
        const alerta = document.getElementById('alertDriveCadastro');

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Criando pasta no Drive...';
        alerta.className = 'alert alert-info py-2 px-3 small border-0 rounded-3';
        alerta.textContent = 'Criando pasta no Google Drive...';

        try {
            const fd = new FormData();
            fd.append('serial', serial);
            const resp = await fetch('criar_pasta_drive.php', { method: 'POST', body: fd });
            const data = await resp.json();

            if (data.sucesso) {
                document.getElementById('cadastroLinkDrive').value = data.link || '';
                alerta.className = 'alert alert-success py-2 px-3 small border-0 rounded-3';
                alerta.textContent = '✅ Pasta criada no Google Drive! Salvando cadastro...';
                // Aguarda 600ms para o usuário ver o sucesso, depois envia o form
                setTimeout(() => { formCadastroGP.submit(); }, 600);
            } else {
                alerta.className = 'alert alert-warning py-2 px-3 small border-0 rounded-3';
                alerta.textContent = '⚠️ Não foi possível criar a pasta no Drive: ' + (data.erro || 'Erro desconhecido') + '. O cadastro será salvo sem o link.';
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-check-lg me-2"></i> Cadastrar mesmo assim';
                // Permite que o usuário tente enviar manualmente
                formCadastroGP.removeEventListener('submit', arguments.callee);
            }
        } catch (err) {
            alerta.className = 'alert alert-warning py-2 px-3 small border-0 rounded-3';
            alerta.textContent = '⚠️ Erro de conexão ao criar pasta no Drive. O cadastro será salvo sem o link.';
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check-lg me-2"></i> Cadastrar mesmo assim';
            formCadastroGP.removeEventListener('submit', arguments.callee);
        }
    });
}
</script>

<?php
$js_extra = '';
include 'footer.php';
?>
