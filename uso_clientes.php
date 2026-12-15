<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/header.php';
?>
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h1 class="mb-1" style="font-size:1.6rem"><i class="bi bi-activity me-2" style="color:var(--primary)"></i>Uso do GestãoPro</h1>
            <p class="mb-0" style="color:var(--text-muted);font-size:.85rem">Acessos dos clientes nos últimos 30 dias, associados pelo ID da API e conferidos pelo SERIAL.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span id="badge-origem-uso" class="badge rounded-pill" style="font-size:.75rem;background:var(--primary-light);color:var(--primary);display:none;">—</span>
            <span id="badge-hora-uso" style="font-size:.75rem;color:var(--text-muted)"></span>
            <button id="btn-atualizar-uso" class="btn btn-primary btn-sm"><i class="bi bi-arrow-clockwise me-1" id="ico-atualizar-uso"></i>Atualizar</button>
        </div>
    </div>
    <section class="uso-dashboard mb-4" aria-label="Resumo percentual de uso dos clientes">
        <div class="uso-dashboard-heading">
            <div>
                <span class="uso-dashboard-kicker">VISÃO GERAL</span>
                <h2 class="uso-dashboard-title">Uso do sistema por último acesso</h2>
                <p class="uso-dashboard-caption mb-0">Percentuais calculados sobre os clientes listados abaixo, considerando os últimos 30 dias.</p>
            </div>
        </div>
        <div class="uso-dashboard-cards">
            <article class="uso-dashboard-card uso-dashboard-total">
                <span class="uso-dashboard-icon"><i class="bi bi-people"></i></span>
                <span class="uso-dashboard-copy">
                    <span class="uso-dashboard-label">Total de clientes</span>
                    <strong class="uso-dashboard-count" id="uso-total-clientes">—</strong>
                    <span class="uso-dashboard-percent">na lista</span>
                </span>
            </article>
            <article class="uso-dashboard-card uso-dashboard-recente">
                <span class="uso-dashboard-icon"><i class="bi bi-check-circle"></i></span>
                <span class="uso-dashboard-copy">
                    <span class="uso-dashboard-label">Acesso hoje ou ontem</span>
                    <strong class="uso-dashboard-count" id="uso-clientes-recentes">—</strong>
                    <span class="uso-dashboard-percent" id="uso-percentual-recente">—</span>
                </span>
            </article>
            <article class="uso-dashboard-card uso-dashboard-atencao">
                <span class="uso-dashboard-icon"><i class="bi bi-clock"></i></span>
                <span class="uso-dashboard-copy">
                    <span class="uso-dashboard-label">Acesso há 2 dias</span>
                    <strong class="uso-dashboard-count" id="uso-clientes-atencao">—</strong>
                    <span class="uso-dashboard-percent" id="uso-percentual-atencao">—</span>
                </span>
            </article>
            <article class="uso-dashboard-card uso-dashboard-inativo">
                <span class="uso-dashboard-icon"><i class="bi bi-exclamation-circle"></i></span>
                <span class="uso-dashboard-copy">
                    <span class="uso-dashboard-label">Mais de 2 dias ou sem acesso</span>
                    <strong class="uso-dashboard-count" id="uso-clientes-inativos">—</strong>
                    <span class="uso-dashboard-percent" id="uso-percentual-inativo">—</span>
                </span>
            </article>
            <article class="uso-dashboard-card uso-dashboard-bloqueado">
                <span class="uso-dashboard-icon"><i class="bi bi-lock"></i></span>
                <span class="uso-dashboard-copy">
                    <span class="uso-dashboard-label">Sistema bloqueado</span>
                    <strong class="uso-dashboard-count" id="uso-clientes-bloqueados">—</strong>
                    <span class="uso-dashboard-percent">DDU = -1</span>
                </span>
            </article>
            <article class="uso-dashboard-card uso-dashboard-financeiro">
                <span class="uso-dashboard-icon"><i class="bi bi-receipt"></i></span>
                <span class="uso-dashboard-copy">
                    <span class="uso-dashboard-label">Financeiro atrasado</span>
                    <strong class="uso-dashboard-count" id="uso-clientes-financeiro">—</strong>
                    <span class="uso-dashboard-percent">conforme situação da mesa</span>
                </span>
            </article>
        </div>
        <div class="uso-dashboard-progress" role="img" aria-label="Distribuição percentual de clientes por último acesso">
            <span class="uso-progress-recente" id="uso-barra-recente"></span>
            <span class="uso-progress-atencao" id="uso-barra-atencao"></span>
            <span class="uso-progress-inativo" id="uso-barra-inativo"></span>
        </div>
        <div class="uso-dashboard-legend">
            <span><i class="uso-legend-dot uso-progress-recente"></i>Acesso recente</span>
            <span><i class="uso-legend-dot uso-progress-atencao"></i>Atenção</span>
            <span><i class="uso-legend-dot uso-progress-inativo"></i>Baixo/sem uso recente</span>
        </div>
    </section>
    <div class="card border-0">
        <div class="card-body p-0">
            <div id="uso-status" class="px-4 py-3 small" style="color:var(--text-muted)">Carregando dados de uso…</div>
            <ul class="nav nav-tabs px-4 pt-2" id="usoAbas" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold" id="aba-acesso-tab" data-bs-toggle="tab" data-bs-target="#aba-acesso" type="button" role="tab" aria-controls="aba-acesso" aria-selected="true">
                        <i class="bi bi-clock-history me-1"></i>Último Acesso
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold" id="aba-contato-tab" data-bs-toggle="tab" data-bs-target="#aba-contato" type="button" role="tab" aria-controls="aba-contato" aria-selected="false">
                        <i class="bi bi-chat-square-text me-1"></i>Último Contato
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold" id="aba-continuidade-tab" data-bs-toggle="tab" data-bs-target="#aba-continuidade" type="button" role="tab" aria-controls="aba-continuidade" aria-selected="false">
                        <i class="bi bi-pause-circle me-1"></i>Continuidade interrompida
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold" id="aba-acompanhamento-tab" data-bs-toggle="tab" data-bs-target="#aba-acompanhamento" type="button" role="tab" aria-controls="aba-acompanhamento" aria-selected="false">
                        <i class="bi bi-chat-square-text me-1"></i>Acompanhamento
                    </button>
                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link fw-bold" id="aba-implantacao-valida-tab" data-bs-toggle="tab" data-bs-target="#aba-implantacao-valida" type="button" role="tab" aria-controls="aba-implantacao-valida" aria-selected="false">
                                        <i class="bi bi-check-square me-1"></i>Implantação validação
                                    </button>
                                </li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="aba-acesso" role="tabpanel" aria-labelledby="aba-acesso-tab">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr style="background:var(--bg-body);font-size:.72rem;text-transform:uppercase;color:var(--text-muted)">
                                <th class="px-4 py-3">Cliente</th><th>Último Acesso</th><th>Faturamento</th><th>Situação</th><th>ID API</th><th>SERIAL cadastrado</th><th>Conferência SERIAL</th><th>Detalhes</th>
                            </tr></thead>
                            <tbody id="uso-clientes-acesso"></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="aba-contato" role="tabpanel" aria-labelledby="aba-contato-tab">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr style="background:var(--bg-body);font-size:.72rem;text-transform:uppercase;color:var(--text-muted)">
                                <th class="px-4 py-3">Cliente</th><th>Último Contato</th><th>Faturamento</th><th>Situação</th><th>ID API</th><th>SERIAL cadastrado</th><th>Conferência SERIAL</th><th>Detalhes</th>
                            </tr></thead>
                            <tbody id="uso-clientes-contato"></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="aba-continuidade" role="tabpanel" aria-labelledby="aba-continuidade-tab">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr style="background:var(--bg-body);font-size:.72rem;text-transform:uppercase;color:var(--text-muted)">
                                <th class="px-4 py-3">Cliente</th><th>Último Contato</th><th>Faturamento</th><th>Situação</th><th>ID API</th><th>SERIAL cadastrado</th><th>Conferência SERIAL</th><th>Detalhes</th>
                            </tr></thead>
                            <tbody id="uso-clientes-continuidade"></tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane fade" id="aba-acompanhamento" role="tabpanel" aria-labelledby="aba-acompanhamento-tab">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3">
                        <p id="acompanhamento-status" class="small text-muted mb-0" aria-live="polite">Abra esta guia para carregar o contato mais recente de cada cliente.</p>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="btn-atualizar-acompanhamentos"><i class="bi bi-arrow-clockwise me-1"></i>Atualizar acompanhamentos</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr style="background:var(--bg-body);font-size:.72rem;text-transform:uppercase;color:var(--text-muted)">
                                <th class="px-4 py-3">Cliente</th><th>Último contato</th><th>Registro do acompanhamento</th><th>ID API</th><th>Abrir no GestãoPro</th>
                            </tr></thead>
                            <tbody id="uso-clientes-acompanhamento"><tr><td colspan="5" class="text-center py-4 text-muted">Abra a guia para consultar os acompanhamentos.</td></tr></tbody>
                        </table>
                    </div>
                </div>
                                <div class="tab-pane fade" id="aba-implantacao-valida" role="tabpanel" aria-labelledby="aba-implantacao-valida-tab">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3">
                                        <p id="implante-valida-status" class="small text-muted mb-0" aria-live="polite">Abra esta guia para carregar os clientes com status de validação.</p>
                                        <button type="button" class="btn btn-outline-primary btn-sm" id="btn-atualizar-implante-valida"><i class="bi bi-arrow-clockwise me-1"></i>Atualizar</button>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead><tr style="background:var(--bg-body);font-size:.72rem;text-transform:uppercase;color:var(--text-muted)">
                                                <th class="px-4 py-3">Cliente</th><th>ID API</th><th>Status</th><th>Último Acesso</th><th>Situação</th><th>Detalhes</th>
                                            </tr></thead>
                                            <tbody id="uso-clientes-implante-valida"><tr><td colspan="6" class="text-center py-4 text-muted">Abra a guia para consultar os clientes com validação.</td></tr></tbody>
                                        </table>
                                    </div>
                                </div>
            </div>
        </div>
    </div>
</div>
<style>
@keyframes spin{to{transform:rotate(360deg)}}
.spin{animation:spin .7s linear infinite;display:inline-block}
.uso-acesso-verde > * { background-color:#dcfce7 !important; color:#166534; }
.uso-acesso-laranja > * { background-color:#ffedd5 !important; color:#9a3412; }
.uso-acesso-vermelho > * { background-color:#fee2e2 !important; color:#991b1b; }
.table-hover > tbody > .uso-acesso-verde:hover > * { background-color:#bbf7d0 !important; }
.table-hover > tbody > .uso-acesso-laranja:hover > * { background-color:#fed7aa !important; }
.table-hover > tbody > .uso-acesso-vermelho:hover > * { background-color:#fecaca !important; }
[data-theme="dark"] .table tbody .uso-acesso-verde > td { background-color:#173d2b !important; color:#86efac !important; }
[data-theme="dark"] .table tbody .uso-acesso-laranja > td { background-color:#4a321a !important; color:#fdba74 !important; }
[data-theme="dark"] .table tbody .uso-acesso-vermelho > td { background-color:#4a2428 !important; color:#fca5a5 !important; }
[data-theme="dark"] .table.table-hover tbody .uso-acesso-verde:hover > td { background-color:#205238 !important; }
[data-theme="dark"] .table.table-hover tbody .uso-acesso-laranja:hover > td { background-color:#614223 !important; }
[data-theme="dark"] .table.table-hover tbody .uso-acesso-vermelho:hover > td { background-color:#603036 !important; }
.uso-contato-verde > * { background-color:#dcfce7 !important; color:#166534; }
.uso-contato-laranja > * { background-color:#ffedd5 !important; color:#9a3412; }
.uso-contato-vermelho > * { background-color:#fee2e2 !important; color:#991b1b; }
.table-hover > tbody > .uso-contato-verde:hover > * { background-color:#bbf7d0 !important; }
.table-hover > tbody > .uso-contato-laranja:hover > * { background-color:#fed7aa !important; }
.table-hover > tbody > .uso-contato-vermelho:hover > * { background-color:#fecaca !important; }
[data-theme="dark"] .table tbody .uso-contato-verde > td { background-color:#173d2b !important; color:#86efac !important; }
[data-theme="dark"] .table tbody .uso-contato-laranja > td { background-color:#4a321a !important; color:#fdba74 !important; }
[data-theme="dark"] .table tbody .uso-contato-vermelho > td { background-color:#4a2428 !important; color:#fca5a5 !important; }
[data-theme="dark"] .table.table-hover tbody .uso-contato-verde:hover > td { background-color:#205238 !important; }
[data-theme="dark"] .table.table-hover tbody .uso-contato-laranja:hover > td { background-color:#614223 !important; }
[data-theme="dark"] .table.table-hover tbody .uso-contato-vermelho:hover > td { background-color:#603036 !important; }
.uso-contato-pendente > td:first-child { box-shadow:inset 4px 0 #f59e0b; }
.uso-contato-pendente-label { display:inline-flex; margin-top:5px; padding:2px 6px; border-radius:4px; color:#92400e; background:#fef3c7; font-size:.67rem; font-weight:700; }
[data-theme="dark"] .uso-contato-pendente-label { color:#fde68a; background:#78350f; }
.uso-faturamento-badge { display:inline-flex; align-items:center; padding:4px 8px; border-radius:999px; font-size:.70rem; font-weight:700; white-space:nowrap; }
.uso-faturamento-ok { color:#166534; background:#dcfce7; }
.uso-faturamento-pendente { color:#92400e; background:#fef3c7; }
.uso-faturamento-neutro { color:#475569; background:#e2e8f0; }
[data-theme="dark"] .uso-faturamento-ok { color:#86efac; background:#173d2b; }
[data-theme="dark"] .uso-faturamento-pendente { color:#fde68a; background:#78350f; }
[data-theme="dark"] .uso-faturamento-neutro { color:#cbd5e1; background:#334155; }
.uso-situacao-badge { display:inline-flex; align-items:center; gap:5px; padding:4px 8px; border-radius:999px; font-size:.70rem; font-weight:700; white-space:nowrap; }
.uso-situacao-bloqueado { color:#991b1b; background:#fee2e2; }
.uso-situacao-financeiro { color:#92400e; background:#fef3c7; }
.uso-situacao-interrompida { color:#9a3412; background:#ffedd5; }
.uso-situacao-normal { color:#166534; background:#dcfce7; }
[data-theme="dark"] .uso-situacao-bloqueado { color:#fca5a5; background:#4a2428; }
[data-theme="dark"] .uso-situacao-financeiro { color:#fde68a; background:#78350f; }
[data-theme="dark"] .uso-situacao-interrompida { color:#fdba74; background:#4a321a; }
[data-theme="dark"] .uso-situacao-normal { color:#86efac; background:#173d2b; }
.uso-dashboard { padding:20px; border:1px solid var(--border-color); border-radius:18px; background:var(--bg-card); }
.uso-dashboard-heading { display:flex; justify-content:space-between; align-items:center; margin-bottom:15px; }
.uso-dashboard-kicker { color:var(--primary); font-size:.65rem; font-weight:800; letter-spacing:.14em; }
.uso-dashboard-title { margin:3px 0 2px; color:var(--text-dark); font-size:1.05rem; font-weight:750; }
.uso-dashboard-caption { color:var(--text-muted); font-size:.76rem; }
.uso-dashboard-cards { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:11px; }
.uso-dashboard-card { --uso-accent:#64748b; display:flex; align-items:center; gap:11px; min-width:0; padding:14px; border:1px solid var(--border-color); border-radius:14px; background:var(--bg-body); }
.uso-dashboard-total { --uso-accent:#4361ee; }
.uso-dashboard-recente { --uso-accent:#16a34a; }
.uso-dashboard-atencao { --uso-accent:#ea580c; }
.uso-dashboard-inativo { --uso-accent:#dc2626; }
.uso-dashboard-bloqueado { --uso-accent:#dc2626; }
.uso-dashboard-financeiro { --uso-accent:#b45309; }
.uso-dashboard-icon { display:grid; place-items:center; flex:0 0 36px; height:36px; border-radius:11px; color:var(--uso-accent); background:color-mix(in srgb,var(--uso-accent) 12%,transparent); font-size:1rem; }
.uso-dashboard-copy { display:grid; min-width:0; gap:2px; }
.uso-dashboard-label { color:var(--text-muted); font-size:.69rem; line-height:1.25; }
.uso-dashboard-count { color:var(--text-dark); font-size:1.15rem; line-height:1.2; }
.uso-dashboard-percent { color:var(--uso-accent); font-size:.72rem; font-weight:700; }
.uso-dashboard-progress { display:flex; height:9px; margin-top:17px; overflow:hidden; border-radius:99px; background:var(--bg-body); }
.uso-dashboard-progress > span { width:0; transition:width .35s ease; }
.uso-progress-recente { background:#22c55e; }
.uso-progress-atencao { background:#f97316; }
.uso-progress-inativo { background:#ef4444; }
.uso-dashboard-legend { display:flex; flex-wrap:wrap; gap:15px; margin-top:9px; color:var(--text-muted); font-size:.69rem; }
.uso-dashboard-legend span { display:inline-flex; align-items:center; gap:6px; }
.uso-legend-dot { display:inline-block; width:8px; height:8px; border-radius:50%; }
@media (max-width:900px) { .uso-dashboard-cards { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media (max-width:575px) { .uso-dashboard { padding:15px; } .uso-dashboard-cards { gap:8px; } .uso-dashboard-card { padding:10px; gap:8px; } .uso-dashboard-icon { flex-basis:30px; height:30px; } .uso-dashboard-label { font-size:.62rem; } .uso-dashboard-count { font-size:1rem; } .uso-dashboard-legend { gap:9px; font-size:.64rem; } }
</style>
<div class="modal fade" id="modalDetalhesUso" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content gp-usage-modal">
            <div class="modal-header gp-usage-head">
                <div class="gp-usage-heading"><div class="gp-usage-mark"><i class="bi bi-activity"></i></div><div><span class="gp-usage-kicker">GESTAOPRO / ATIVIDADE</span><h5 class="gp-usage-title" id="modalDetalhesUsoTitulo">Uso do cliente</h5><div class="gp-usage-status">Consulta atualizada pela API da mesa</div></div></div>
                <span class="gp-usage-live"><span class="gp-usage-live-dot"></span> Atualiza&ccedil;&atilde;o for&ccedil;ada</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body gp-usage-body" id="modalDetalhesUsoBody"></div>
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
.gp-usage-metrics { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:9px; }
.gp-usage-card { position:relative; display:flex; align-items:center; gap:11px; min-width:0; min-height:86px; padding:14px 12px; overflow:hidden; border:1px solid var(--border-color); border-radius:15px; background:var(--bg-card); animation:gpUsageEnter .36s both; }
.gp-usage-card:before { position:absolute; inset:0 auto 0 0; width:3px; background:var(--usage-accent,var(--primary)); content:""; }
.gp-usage-card-icon { display:grid; place-items:center; flex:0 0 34px; height:34px; border-radius:11px; color:var(--usage-accent,var(--primary)); background:rgba(67,97,238,.10); font-size:.95rem; }
.gp-usage-card-copy { min-width:0; }
.gp-usage-card-label { display:block; color:var(--text-muted); font-size:.66rem; line-height:1.25; }
.gp-usage-card-value { display:block; margin-top:5px; overflow:hidden; color:var(--text-dark); font-size:.98rem; font-weight:800; line-height:1.1; text-overflow:ellipsis; white-space:nowrap; }
.gp-usage-panel { margin-top:14px; padding:17px 18px; border:1px solid var(--border-color); border-radius:16px; background:var(--bg-card); }
.gp-usage-panel-head { display:flex; align-items:center; gap:10px; margin-bottom:13px; }
.gp-usage-panel-icon { display:grid; place-items:center; flex:0 0 31px; height:31px; border-radius:10px; color:var(--primary); background:var(--primary-light); }
.gp-usage-panel-title { margin:0; color:var(--text-dark); font-size:.86rem; font-weight:750; }
.gp-usage-trend { display:grid; gap:17px; }
.gp-usage-trend-metric { display:grid; min-width:0; gap:8px; }
.gp-usage-trend-heading { display:flex; align-items:center; justify-content:space-between; gap:10px; }
.gp-usage-trend-name { color:var(--text-dark); font-size:.76rem; font-weight:750; }
.gp-usage-trend-total { display:block; margin-top:2px; color:var(--text-muted); font-size:.66rem; }
.gp-usage-trend-change { flex:0 0 auto; color:var(--text-muted); font-size:.72rem; font-weight:750; text-align:right; }
.gp-usage-trend-change.is-up { color:#15803d; }
.gp-usage-trend-change.is-down { color:#c2410c; }
.gp-usage-trend-change small { display:block; color:var(--text-muted); font-size:.61rem; font-weight:500; }
.gp-usage-trend-bars { display:grid; grid-template-columns:repeat(14,minmax(0,1fr)); align-items:stretch; gap:4px; height:72px; }
.gp-usage-trend-day { display:grid; grid-template-rows:1fr auto; min-width:0; gap:4px; text-align:center; }
.gp-usage-trend-day:nth-child(8) { border-left:1px dashed var(--border-color); padding-left:4px; }
.gp-usage-trend-track { display:flex; align-items:end; height:100%; overflow:hidden; border-radius:4px; background:var(--bg-body); }
.gp-usage-trend-bar { display:block; width:100%; min-height:0; border-radius:4px 4px 0 0; background:#94a3b8; }
.gp-usage-trend-day.is-current .gp-usage-trend-bar { background:#0d9488; }
.gp-usage-trend-day small { overflow:hidden; color:var(--text-muted); font-size:.58rem; line-height:1; }
.gp-usage-trend-legend { display:flex; flex-wrap:wrap; gap:12px; color:var(--text-muted); font-size:.65rem; }
.gp-usage-trend-legend span { display:inline-flex; align-items:center; gap:5px; }
.gp-usage-trend-legend i { width:8px; height:8px; border-radius:2px; background:#94a3b8; }
.gp-usage-trend-legend .is-current { background:#0d9488; }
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
@media (max-width:1100px) { .gp-usage-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); } }
@media (max-width:575px) {
    .gp-usage-head { align-items:flex-start; padding:17px 16px; }
    .gp-usage-heading { gap:10px; }
    .gp-usage-mark { flex-basis:40px; height:40px; border-radius:12px; }
    .gp-usage-title { font-size:1rem; }
    .gp-usage-live { display:none; }
    .gp-usage-body { padding:17px 14px 20px; }
    .gp-usage-kpis, .gp-usage-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
    .gp-usage-card { min-height:76px; padding:11px 9px; gap:8px; }
    .gp-usage-card-icon { flex-basis:30px; height:30px; }
    .gp-usage-card-label { font-size:.62rem; }
    .gp-usage-card-value { font-size:.87rem; }
    .gp-usage-toolbar { align-items:flex-start; flex-direction:column; }
    .gp-usage-panel { padding:14px 12px; }
}
@media (prefers-reduced-motion:reduce) { .gp-usage-card { animation:none; } }
</style>

<script>
(() => {
    const tbodyAcesso = document.getElementById('uso-clientes-acesso');
    const tbodyContato = document.getElementById('uso-clientes-contato');
    const tbodyContinuidade = document.getElementById('uso-clientes-continuidade');
    const tbodyAcompanhamento = document.getElementById('uso-clientes-acompanhamento');
    const statusAcompanhamento = document.getElementById('acompanhamento-status');
    const btnAcompanhamento = document.getElementById('btn-atualizar-acompanhamentos');
    let acompanhamentosCarregados = false;
    let carregandoAcompanhamentos = false;
    let forcarAcompanhamentosPendente = false;
    const status = document.getElementById('uso-status');
    const btn = document.getElementById('btn-atualizar-uso');
    const icoBtn = document.getElementById('ico-atualizar-uso');
    const badgeOrigem = document.getElementById('badge-origem-uso');
    const badgeHora = document.getElementById('badge-hora-uso');
    let clientesUsoAtual = [];
    let contatosPorClienteAtual = new Map();
    let detalhesPorClienteAtual = new Map();
    const acessosAtualizados = new Map();
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const parseDataAcompanhamento = value => {
        if (value === null || value === undefined || value === '') return null;
        const text = String(value).trim();
        const br = text.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/);
        if (br) {
            return new Date(Number(br[3]), Number(br[2]) - 1, Number(br[1]), Number(br[4] || 0), Number(br[5] || 0), Number(br[6] || 0));
        }
        const iso = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T\s](\d{1,2}):(\d{2})(?::(\d{2}))?)?/);
        const date = iso
            ? new Date(Number(iso[1]), Number(iso[2]) - 1, Number(iso[3]), Number(iso[4] || 0), Number(iso[5] || 0), Number(iso[6] || 0))
            : new Date(text);
        return Number.isNaN(date.getTime()) ? null : date;
    };
    const obterHoraAcompanhamento = value => {
        if (value === null || value === undefined || value === '') return null;
        const text = String(value).trim();
        const iso = text.match(/T(\d{1,2}):(\d{2})(?::(\d{2}))?/);
        if (iso) return [Number(iso[1]), Number(iso[2]), Number(iso[3] || 0)];
        const br = text.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
        if (br) return [Number(br[1]), Number(br[2]), Number(br[3] || 0)];
        const date = parseDataAcompanhamento(text);
        return date ? [date.getHours(), date.getMinutes(), date.getSeconds()] : null;
    };
    const obterMaisRecente = dados => {
        const candidatos = [];
        const chavesData = /^(DATA|DATA_CONTATO|DATA_ACOMPANHAMENTO|DATA_CADASTRO|DATA_REGISTRO|CRIADO_EM|CREATED_AT|DT_CADASTRO|DTHR|DATAHORA|DATE|TIMESTAMP)$/i;
        const chavesHora = /^(HORA|HORARIO|HORAREAL_RETORNO|HORA_RETORNO|HORA_CONTATO|HRACOMP|HORA_ACOMPANHAMENTO)$/i;
        const chavesTexto = /^(CONTATO|DESCRICAO|DETALHE|MENSAGEM|TEXTO|OBSERVACAO|ACOMPANHAMENTO|HISTORICO|REGISTRO)$/i;
        const visitar = (valor, profundidade = 0) => {
            if (!valor || typeof valor !== 'object' || profundidade > 12) return;
            if (Array.isArray(valor)) { valor.forEach(item => visitar(item, profundidade + 1)); return; }

            const entradas = Object.entries(valor);
            const dataItem = entradas.find(([chave, item]) => chavesData.test(chave) && parseDataAcompanhamento(item));
            const textoItem = entradas.find(([chave, item]) => chavesTexto.test(chave) && (typeof item === 'string' || typeof item === 'number'));
            if (dataItem) {
                let data = parseDataAcompanhamento(dataItem[1]);
                const horaItem = entradas.find(([chave, item]) => chavesHora.test(chave) && obterHoraAcompanhamento(item));
                if (data && horaItem) {
                    const hora = obterHoraAcompanhamento(horaItem[1]);
                    data = new Date(data.getFullYear(), data.getMonth(), data.getDate(), hora[0], hora[1], hora[2], 0);
                }
                const texto = textoItem ? String(textoItem[1]).trim() : '';
                candidatos.push({data, texto});
            }
            entradas.forEach(([, item]) => visitar(item, profundidade + 1));
        };
        visitar(dados);
        return candidatos.sort((a, b) => b.data - a.data)[0] || null;
    };
    async function carregarAcompanhamentos(forcar = false) {
        if (carregandoAcompanhamentos || (!forcar && acompanhamentosCarregados)) return;
        if (!clientesUsoAtual.length) {
            acompanhamentosCarregados = false;
            statusAcompanhamento.textContent = 'Aguarde o carregamento da lista de clientes e tente novamente.';
            tbodyAcompanhamento.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Carregando a lista de clientes. Tente novamente em instantes.</td></tr>';
            return;
        }
        if (promessaImplantesValida) {
            await promessaImplantesValida;
        } else if (!implantacoesCarregadas) {
            await carregarImplantesValida(false, false);
        }
        const clientesParaAcompanhamento = clientesUsoAtual.filter(cliente => {
            const id = String(cliente.id_cliente_api || '').trim();
            return /^\d+$/.test(id) && !idsClientesValidacao.has(id);
        });
        const ids = [...new Set(clientesParaAcompanhamento.map(cliente => String(cliente.id_cliente_api || '').trim()))];
        if (!ids.length) {
            acompanhamentosCarregados = false;
            tbodyAcompanhamento.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted">Nenhum cliente disponível para acompanhamento.</td></tr>';
            statusAcompanhamento.textContent = 'Não há clientes fora da guia Implantação validação para consultar.';
            return;
        }
        carregandoAcompanhamentos = true;
        btnAcompanhamento.disabled = true;
        statusAcompanhamento.textContent = `Consultando os acompanhamentos de ${ids.length.toLocaleString('pt-BR')} clientes…`;
        tbodyAcompanhamento.innerHTML = '<tr><td colspan="5" class="text-center py-4"><span class="spinner-border spinner-border-sm text-primary me-2" role="status"></span>Carregando os registros mais recentes…</td></tr>';
        try {
            const parametros = new URLSearchParams({endpoint:'acompanhamentos_cliente_lote', ids:ids.join(',')});
            if (forcar) parametros.set('forcar', '1');
            const response = await fetch(`api_gestaopro_bridge.php?${parametros.toString()}`, {cache:'no-store',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
            const json = await response.json();
            if (!response.ok || !json.sucesso) throw new Error(json.erro || 'Não foi possível carregar os acompanhamentos.');
            const dadosPorId = json.dados || {};
            const linhas = clientesParaAcompanhamento.map(cliente => {
                const id = String(cliente.id_cliente_api);
                const leituraDisponivel = Object.prototype.hasOwnProperty.call(dadosPorId, id);
                const ultimo = leituraDisponivel ? obterMaisRecente(dadosPorId[id]) : null;
                const dataTexto = ultimo ? new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short'}).format(ultimo.data) : `<span class="text-muted">${leituraDisponivel ? 'Sem acompanhamento registrado' : 'Leitura indisponível'}</span>`;
                const mensagem = ultimo?.texto ? esc(ultimo.texto) : '<span class="text-muted">Sem texto no registro</span>';
                const link = `https://interno.gestaopro.srv.br/?cliente=${encodeURIComponent(id)}&aba=implantacao`;
                const rowClass = contactRowLevel(ultimo?.data);
                return {cliente, ultimo, html:`<tr class="${rowClass}"><td class="px-4 fw-semibold">${esc(cliente.fantasia || 'Cliente')}</td><td class="text-nowrap">${dataTexto}</td><td style="min-width:260px;white-space:normal">${mensagem}</td><td>${esc(id)}</td><td><a class="btn btn-sm btn-outline-success" href="${link}" target="_blank" rel="noopener noreferrer"><i class="bi bi-box-arrow-up-right me-1"></i>Abrir</a></td></tr>`};
            }).sort((a,b) => (b.ultimo?.data.getTime() ?? Number.NEGATIVE_INFINITY) - (a.ultimo?.data.getTime() ?? Number.NEGATIVE_INFINITY) || String(a.cliente.fantasia || '').localeCompare(String(b.cliente.fantasia || ''),'pt-BR'));
            tbodyAcompanhamento.innerHTML = linhas.map(linha => linha.html).join('') || '<tr><td colspan="5" class="text-center py-4 text-muted">Nenhum cliente encontrado.</td></tr>';
            const semResposta = Array.isArray(json.ids_sem_dados) ? json.ids_sem_dados.length : 0;
            statusAcompanhamento.textContent = `Ordenado pelo contato mais recente · ${linhas.filter(linha => linha.ultimo).length.toLocaleString('pt-BR')} com acompanhamento${semResposta ? ` · ${semResposta.toLocaleString('pt-BR')} sem leitura disponível` : ''} · ${json.origem === 'cache' ? 'cache' : 'API'} · ${json.gerado_em || ''}`;
            acompanhamentosCarregados = true;
            forcarAcompanhamentosPendente = false;
        } catch (error) {
            statusAcompanhamento.textContent = error.message || 'Falha ao carregar os acompanhamentos.';
            tbodyAcompanhamento.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-danger">Não foi possível carregar os acompanhamentos. Tente atualizar novamente.</td></tr>';
        } finally {
            carregandoAcompanhamentos = false;
            btnAcompanhamento.disabled = false;
        }
    }
    document.getElementById('aba-acompanhamento-tab').addEventListener('shown.bs.tab', () => {
        carregarAcompanhamentos(forcarAcompanhamentosPendente);
    });
    btnAcompanhamento.addEventListener('click', () => carregarAcompanhamentos(true));
    // Nova guia: Implantação validação
    const tbodyImplanteValida = document.getElementById('uso-clientes-implante-valida');
    const statusImplanteValida = document.getElementById('implante-valida-status');
    const btnAtualizarImplanteValida = document.getElementById('btn-atualizar-implante-valida');
    let implantacoesCarregadas = false;
    let carregandoImplantes = false;
    let promessaImplantesValida = null;
    let idsClientesValidacao = new Set();
    const findSerial = value => {
        if (!value || typeof value !== 'object') return '';
        for (const [key, item] of Object.entries(value)) {
            const normalizedKey = key.toUpperCase();
            if ((normalizedKey === 'SERIAL' || normalizedKey === 'SERIAIS') && (typeof item === 'string' || typeof item === 'number')) return String(item);
            if (normalizedKey === 'SERIAIS' && Array.isArray(item)) {
                const serial = item.find(entry => typeof entry === 'string' || typeof entry === 'number');
                if (serial !== undefined) return String(serial);
            }
            const found = findSerial(item);
            if (found) return found;
        }
        return '';
    };
    const normalizeSerial = value => String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]/gi, '')
        .toUpperCase();
    const lastAccess = data => {
        const values = [data?.resumo?.ULTIMO, data?.utilizacao_mesa?.ultimoLogin, data?.utilizacao_mesa?.ULTIMO_LOGIN];
        if (Array.isArray(data?.usuarios)) data.usuarios.forEach(user => values.push(user?.ULTIMO, user?.ultimo, user?.ultimoAcesso));
        return values.reduce((latest, value) => {
            if (!value) return latest;
            const date = new Date(value);
            return !Number.isNaN(date.getTime()) && (!latest || date > latest) ? date : latest;
        }, null);
    };
    const formatLastAccess = date => date
        ? new Intl.DateTimeFormat('pt-BR', {dateStyle:'short', timeStyle:'short'}).format(date)
        : 'Sem acesso no período';
    const lastContact = clienteMesa => {
        const contatos = Array.isArray(clienteMesa?.CONTATOS) ? clienteMesa.CONTATOS : [];
        return contatos.reduce((latest, contato) => {
            if (!contato || typeof contato !== 'object') return latest;
            const value = contato.data || contato.DATA || contato.data_contato || contato.DATA_CONTATO;
            const date = value ? new Date(value) : null;
            if (!date || Number.isNaN(date.getTime())) return latest;
            return !latest || date > latest.date ? {date, contato} : latest;
        }, null);
    };
    const contactSummary = ultimoContato => {
        if (!ultimoContato) return '';
        const contato = ultimoContato.contato;
        const canal = contato.canal || contato.CANAL || '';
        const quem = contato.quem || contato.QUEM || '';
        const detalhe = contato.detalhe || contato.DETALHE || '';
        return [canal, quem, detalhe].filter(Boolean).join(' - ');
    };
    const contactedByVinicius = ultimoContato => contactSummary(ultimoContato)
        .toLocaleLowerCase('pt-BR').includes('chat - vinicius ferreira');
    const formatLastContact = ultimoContato => {
        if (!ultimoContato) return '<span class="text-muted">Sem contato registrado</span><div class="uso-contato-pendente-label">Ainda não contatado por Vinicius</div>';
        const resumo = contactSummary(ultimoContato);
        const dataFormatada = new Intl.DateTimeFormat('pt-BR', {dateStyle:'short', timeStyle:'short'}).format(ultimoContato.date);
        const alertaContato = contactedByVinicius(ultimoContato)
            ? ''
            : '<div class="uso-contato-pendente-label">Ainda não contatado por Vinicius</div>';
        return `${esc(dataFormatada)}${resumo ? `<div class="small text-muted">${esc(resumo)}</div>` : ''}${alertaContato}`;
    };
    const situacaoCliente = cliente => {
        const clienteMesa = contatosPorClienteAtual.get(String(cliente.id_cliente_api));
        const detalhes = detalhesPorClienteAtual.get(String(cliente.id_cliente_api));
        const ddu = detalhes?.DDU;
        const possuiDdu = ddu !== null && ddu !== undefined && String(ddu).trim() !== '';
        const dduBloqueado = possuiDdu && Number(ddu) === -1;
        const continuidadeInterrompida = ['T', '1', 'TRUE', 'S', 'SIM'].includes(String(clienteMesa?.CONTINUIDADE_INTERROMPIDA ?? '').trim().toUpperCase());
        const financeiroAtrasado = ['T', '1', 'TRUE', 'S', 'SIM'].includes(String(clienteMesa?.FINANCEIRO_ATRASO ?? '').trim().toUpperCase());
        return {
            sistemaBloqueado: possuiDdu ? dduBloqueado : continuidadeInterrompida,
            dduBloqueado,
            continuidadeInterrompida,
            financeiroAtrasado
        };
    };
    const accessCategory = date => {
        if (!date) return 'inativo';
        const today = new Date();
        const todayOrdinal = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate());
        const accessOrdinal = Date.UTC(date.getFullYear(), date.getMonth(), date.getDate());
        const daysSinceAccess = Math.floor((todayOrdinal - accessOrdinal) / 86400000);
        if (daysSinceAccess >= 0 && daysSinceAccess <= 1) return 'recente';
        if (daysSinceAccess === 2) return 'atencao';
        return 'inativo';
    };
    const accessRowLevel = date => ({
        recente: 'uso-acesso-verde',
        atencao: 'uso-acesso-laranja',
        inativo: 'uso-acesso-vermelho'
    })[accessCategory(date)];
    const contactCategory = date => {
        if (!date) return 'vermelho';
        const now = new Date();
        const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        const contact = new Date(date.getFullYear(), date.getMonth(), date.getDate());
        const todayOrdinal = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate());
        const contactOrdinal = Date.UTC(contact.getFullYear(), contact.getMonth(), contact.getDate());
        const daysSinceContact = Math.floor((todayOrdinal - contactOrdinal) / 86400000);
        if (daysSinceContact === 0) return 'verde';
        if (daysSinceContact >= 1 && daysSinceContact < 3) return 'laranja';
        return 'vermelho';
    };
    const contactRowLevel = date => ({
        verde: 'uso-contato-verde',
        laranja: 'uso-contato-laranja',
        vermelho: 'uso-contato-vermelho'
    })[contactCategory(date)];
    const updateAccessRowLevel = (row, date) => {
        if (!row) return;
        row.classList.remove('uso-acesso-verde', 'uso-acesso-laranja', 'uso-acesso-vermelho');
        row.classList.add(accessRowLevel(date));
    };
    function atualizarDashboardUso() {
        const total = clientesUsoAtual.length;
        const contagens = {recente:0, atencao:0, inativo:0};
        clientesUsoAtual.forEach(cliente => {
            const data = acessosAtualizados.has(String(cliente.id_cliente_api))
                ? acessosAtualizados.get(String(cliente.id_cliente_api))
                : lastAccess(cliente.dados);
            contagens[accessCategory(data)]++;
        });
        const situacaoContagens = {bloqueados:0, financeiro:0};
        clientesUsoAtual.forEach(cliente => {
            const situacao = situacaoCliente(cliente);
            if (situacao.sistemaBloqueado) situacaoContagens.bloqueados++;
            else if (situacao.financeiroAtrasado) situacaoContagens.financeiro++;
        });
        const percentual = quantidade => total ? `${(quantidade * 100 / total).toLocaleString('pt-BR', {maximumFractionDigits:1})}%` : '0%';
        document.getElementById('uso-total-clientes').textContent = total.toLocaleString('pt-BR');
        document.getElementById('uso-clientes-recentes').textContent = contagens.recente.toLocaleString('pt-BR');
        document.getElementById('uso-clientes-atencao').textContent = contagens.atencao.toLocaleString('pt-BR');
        document.getElementById('uso-clientes-inativos').textContent = contagens.inativo.toLocaleString('pt-BR');
        document.getElementById('uso-clientes-bloqueados').textContent = situacaoContagens.bloqueados.toLocaleString('pt-BR');
        document.getElementById('uso-clientes-financeiro').textContent = situacaoContagens.financeiro.toLocaleString('pt-BR');
        document.getElementById('uso-percentual-recente').textContent = percentual(contagens.recente);
        document.getElementById('uso-percentual-atencao').textContent = percentual(contagens.atencao);
        document.getElementById('uso-percentual-inativo').textContent = percentual(contagens.inativo);
        document.getElementById('uso-barra-recente').style.width = percentual(contagens.recente);
        document.getElementById('uso-barra-atencao').style.width = percentual(contagens.atencao);
        document.getElementById('uso-barra-inativo').style.width = percentual(contagens.inativo);
        document.querySelector('.uso-dashboard-progress').setAttribute(
            'aria-label',
            `De ${total} clientes: ${percentual(contagens.recente)} com acesso hoje ou ontem, ${percentual(contagens.atencao)} com acesso há 2 dias e ${percentual(contagens.inativo)} com acesso há mais de 2 dias ou sem acesso.`
        );
    }
    async function carregar(forcar = false, somenteCache = false) {
        btn.disabled = true;
        if (icoBtn) icoBtn.classList.add('spin');
        status.textContent = somenteCache ? 'Carregando última consulta salva…' : 'Consultando uso dos clientes…';
        try {
            const parametros = new URLSearchParams({endpoint:'uso', dias:'30'});
            if (forcar) parametros.set('forcar', '1');
            if (somenteCache) parametros.set('somente_cache', '1');
            const url = `api_gestaopro_bridge.php?${parametros.toString()}`;
            const response = await fetch(url, {cache:'no-store', headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
            const json = await response.json();

            let contatosPorCliente = new Map();
            try {
                const parametrosMesa = new URLSearchParams({endpoint:'mesa', usuario:'53', secoes:'clientes'});
                if (forcar) parametrosMesa.set('forcar', '1');
                if (somenteCache) parametrosMesa.set('somente_cache', '1');
                const responseMesa = await fetch(`api_gestaopro_bridge.php?${parametrosMesa.toString()}`, {cache:'no-store', headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
                const jsonMesa = await responseMesa.json();
                if (responseMesa.ok && jsonMesa.sucesso) {
                    const clientesMesa = Array.isArray(jsonMesa.dados?.clientes) ? jsonMesa.dados.clientes : [];
                    contatosPorCliente = new Map(clientesMesa.map(clienteMesa => [String(clienteMesa.ID || clienteMesa.ID_CLIENTE || ''), clienteMesa]).filter(([id]) => id));
                }
            } catch (error) {
                // Mantém a tabela funcional se o cache da mesa não estiver disponível.
            }

            if (!response.ok || !json.sucesso) {
                const erro = new Error(json.erro || 'Não foi possível consultar a API.');
                erro.status = response.status;
                throw erro;
            }
            const clientes = [...(json.dados?.clientes || [])];
            let detalhesPorCliente = new Map();
            try {
                const idsClientes = [...new Set(clientes
                    .map(cliente => String(cliente.id_cliente_api || '').trim())
                    .filter(id => /^\d+$/.test(id)))];
                if (idsClientes.length) {
                    const parametrosDetalhes = new URLSearchParams({endpoint:'cliente_detalhes_lote', ids:idsClientes.join(',')});
                    if (forcar) parametrosDetalhes.set('forcar', '1');
                    const responseDetalhes = await fetch(`api_gestaopro_bridge.php?${parametrosDetalhes.toString()}`, {cache:'no-store', headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
                    const jsonDetalhes = await responseDetalhes.json();
                    if (responseDetalhes.ok && jsonDetalhes.sucesso && jsonDetalhes.dados && typeof jsonDetalhes.dados === 'object') {
                        detalhesPorCliente = new Map(Object.entries(jsonDetalhes.dados));
                    }
                }
            } catch (error) {
                // Mantém a tabela funcional usando a situação da mesa se os detalhes não carregarem.
            }
            clientesUsoAtual = clientes;
            contatosPorClienteAtual = contatosPorCliente;
            detalhesPorClienteAtual = detalhesPorCliente;

            const montarLinhaCliente = (cliente, colunaContatoPrimeiro = false) => {
                const ultimoAcesso = lastAccess(cliente.dados);
                const clienteMesa = contatosPorCliente.get(String(cliente.id_cliente_api));
                const ultimoContato = lastContact(clienteMesa);
                const apiSerial = findSerial(cliente.dados)
                    || detalhesPorClienteAtual.get(String(cliente.id_cliente_api))?.SERIAL
                    || '';
                const cadastrado = String(cliente.serial_cadastro || '').trim();
                const serialApiNormalizado = normalizeSerial(apiSerial);
                const serialCadastradoNormalizado = normalizeSerial(cadastrado);
                const fantasiaNormalizada = normalizeSerial(cliente.fantasia);
                const confere = !apiSerial
                    ? 'Não informado pela API'
                    : (serialCadastradoNormalizado && serialApiNormalizado === serialCadastradoNormalizado
                        ? 'Confere'
                        : (!serialCadastradoNormalizado && serialApiNormalizado && serialApiNormalizado === fantasiaNormalizada
                            ? 'Confere pela fantasia'
                            : 'Divergente'));
                const botaoUso = cliente.id_cliente_api
                    ? `<div class="d-flex flex-wrap gap-1">
                        <a class="btn btn-sm btn-outline-success" href="https://interno.gestaopro.srv.br/?cliente=${encodeURIComponent(cliente.id_cliente_api)}&aba=implantacao" target="_blank" rel="noopener noreferrer" title="Abrir acompanhamento no GestãoPro"><i class="bi bi-chat-square-text me-1"></i>Acompanhamento</a>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-detalhes-uso" data-id-api="${esc(cliente.id_cliente_api)}" data-cliente="${esc(cliente.fantasia)}"><i class="bi bi-activity me-1"></i>Uso</button>
                    </div>`
                    : '<span class="text-muted">-</span>';
                const faturamentoStatus = cliente.faturamento_status || 'Pendente';
                const faturamentoClass = faturamentoStatus === 'Tudo configurado'
                    ? 'uso-faturamento-ok'
                    : (faturamentoStatus === 'Não emite' ? 'uso-faturamento-neutro' : 'uso-faturamento-pendente');
                const faturamentoBadge = `<span class="uso-faturamento-badge ${faturamentoClass}">${esc(faturamentoStatus)}</span>`;
                const classificacao = situacaoCliente(cliente);
                const situacoes = [];
                if (classificacao.dduBloqueado) situacoes.push({label:'Sistema bloqueado', className:'uso-situacao-bloqueado', icon:'bi-lock-fill'});
                if (classificacao.continuidadeInterrompida) situacoes.push({label:'Continuidade interrompida', className:'uso-situacao-interrompida', icon:'bi-pause-circle-fill'});
                if (classificacao.financeiroAtrasado) situacoes.push({label:'Financeiro atrasado', className:'uso-situacao-financeiro', icon:'bi-receipt'});
                if (!situacoes.length) situacoes.push({label:'Normal', className:'uso-situacao-normal', icon:'bi-check-circle-fill'});
                const situacaoBadge = `<div class="d-flex flex-wrap gap-1">${situacoes.map(situacao => `<span class="uso-situacao-badge ${situacao.className}"><i class="bi ${situacao.icon}"></i>${esc(situacao.label)}</span>`).join('')}</div>`;
                const dadosBasicos = colunaContatoPrimeiro
                    ? `<td class="px-4 fw-semibold">${esc(cliente.fantasia)}</td><td>${formatLastContact(ultimoContato)}</td><td>${faturamentoBadge}</td><td>${situacaoBadge}</td>`
                    : `<td class="px-4 fw-semibold">${esc(cliente.fantasia)}</td><td>${esc(formatLastAccess(ultimoAcesso))}</td><td>${faturamentoBadge}</td><td>${situacaoBadge}</td>`;
                const rowClass = colunaContatoPrimeiro
                    ? `${contactRowLevel(ultimoContato?.date)}${contactedByVinicius(ultimoContato) ? '' : ' uso-contato-pendente'}`
                    : accessRowLevel(ultimoAcesso);
                return `<tr class="${rowClass}">${dadosBasicos}<td>${esc(cliente.id_cliente_api)}</td><td><code>${esc(cadastrado || '-')}</code></td><td>${esc(confere)}${apiSerial ? `<div class="small text-muted"><code>${esc(apiSerial)}</code></div>` : ''}</td><td>${botaoUso}</td></tr>`;
            };

            const clientesRegulares = clientes.filter(cliente => !situacaoCliente(cliente).continuidadeInterrompida);
            const clientesContinuidade = clientes.filter(cliente => situacaoCliente(cliente).continuidadeInterrompida);
            const ordenarPorContato = (a, b) => {
                const contatoA = lastContact(contatosPorCliente.get(String(a.id_cliente_api)))?.date?.getTime() ?? Number.NEGATIVE_INFINITY;
                const contatoB = lastContact(contatosPorCliente.get(String(b.id_cliente_api)))?.date?.getTime() ?? Number.NEGATIVE_INFINITY;
                return contatoA - contatoB || String(a.fantasia || '').localeCompare(String(b.fantasia || ''), 'pt-BR');
            };
            const clientesPorAcesso = [...clientesRegulares].sort((a, b) => {
                const acessoA = lastAccess(a.dados)?.getTime() ?? Number.NEGATIVE_INFINITY;
                const acessoB = lastAccess(b.dados)?.getTime() ?? Number.NEGATIVE_INFINITY;
                return acessoA - acessoB || String(a.fantasia || '').localeCompare(String(b.fantasia || ''), 'pt-BR');
            });
            const clientesPorContato = [...clientesRegulares].sort(ordenarPorContato);
            const clientesPorContinuidade = clientesContinuidade.sort(ordenarPorContato);

            acessosAtualizados.clear();
            atualizarDashboardUso();
            tbodyAcesso.innerHTML = clientesPorAcesso.map(cliente => montarLinhaCliente(cliente, false)).join('') || '<tr><td colspan="8" class="text-center py-4 text-muted">Nenhum cliente tem ID Cliente API cadastrado.</td></tr>';
            tbodyContato.innerHTML = clientesPorContato.map(cliente => montarLinhaCliente(cliente, true)).join('') || '<tr><td colspan="8" class="text-center py-4 text-muted">Nenhum cliente tem ID Cliente API cadastrado.</td></tr>';
            tbodyContinuidade.innerHTML = clientesPorContinuidade.map(cliente => montarLinhaCliente(cliente, true)).join('') || '<tr><td colspan="8" class="text-center py-4 text-muted">Nenhum cliente com continuidade interrompida.</td></tr>';
            
            const geradoEmTexto = json.gerado_em || 'agora';
            status.textContent = `Período: 30 dias · Atualizado em ${geradoEmTexto} · Origem: ${json.origem === 'cache' ? 'cache salvo' : 'API'}`;
            
            if (badgeHora) {
                badgeHora.textContent = `Atualizado: ${geradoEmTexto}`;
            }
            if (badgeOrigem) {
                badgeOrigem.style.display = 'inline-block';
                badgeOrigem.textContent = json.origem === 'cache' ? '⚡ Cache' : '🌐 API';
                badgeOrigem.style.background = json.origem === 'cache' ? 'var(--success-light)' : 'var(--primary-light)';
                badgeOrigem.style.color = json.origem === 'cache' ? 'var(--success)' : 'var(--primary)';
            }
            if (forcar) {
                acompanhamentosCarregados = false;
                forcarAcompanhamentosPendente = true;
                implantacoesCarregadas = false;
            }
            await carregarImplantesValida(false, somenteCache);
            if (document.getElementById('aba-acompanhamento').classList.contains('active')) {
                carregarAcompanhamentos(forcar || forcarAcompanhamentosPendente);
            }
        } catch (error) {
            if (somenteCache && error.status === 404) {
                status.textContent = 'Ainda não há uma consulta salva. Clique em Atualizar para buscar os dados.';
                tbodyAcesso.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">Nenhum resultado em cache.</td></tr>';
                tbodyContato.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">Nenhum resultado em cache.</td></tr>';
                tbodyContinuidade.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">Nenhum resultado em cache.</td></tr>';
            } else {
                status.textContent = error.message;
                tbodyAcesso.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-danger">Falha ao carregar os dados de uso.</td></tr>';
                tbodyContato.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-danger">Falha ao carregar os dados de uso.</td></tr>';
                tbodyContinuidade.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-danger">Falha ao carregar os dados de uso.</td></tr>';
            }
            clientesUsoAtual = [];
            acessosAtualizados.clear();
            atualizarDashboardUso();
        } finally {
            btn.disabled = false;
            if (icoBtn) icoBtn.classList.remove('spin');
        }
    }
    btn.addEventListener('click', () => carregar(true, false));
    [tbodyAcesso, tbodyContato, tbodyContinuidade, tbodyImplanteValida].forEach(tbody => tbody.addEventListener('click', async event => {
        const button = event.target.closest('.btn-detalhes-uso');
        if (!button) return;
        const modalEl = document.getElementById('modalDetalhesUso');
        const body = document.getElementById('modalDetalhesUsoBody');
        document.getElementById('modalDetalhesUsoTitulo').textContent = `Uso \u2014 ${button.dataset.cliente || 'Cliente'}`;
        body.innerHTML = '<div class="gp-usage-state"><span class="spinner-border text-primary"></span><div>Consultando os dados mais recentes do cliente...</div></div>';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        try {
            const response = await fetch(`api_gestaopro_bridge.php?endpoint=uso&id_cliente_api=${encodeURIComponent(button.dataset.idApi)}&dias=30&forcar=1&apenas_mesa=1`, {headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
            const json = await response.json();
            if (!response.ok || !json.sucesso) throw new Error(json.erro || 'Falha ao consultar uso.');
            const data = json.dados || {};
            const modules = Array.isArray(data.modulos) ? data.modulos : [];
            const users = Array.isArray(data.usuarios) ? data.usuarios : [];
            const summary = data.resumo || {};
            const safe = value => esc(value ?? '-');
            const countLabel = value => value === null || value === undefined || value === '' ? '-' : Number(value).toLocaleString('pt-BR');
            const latest = lastAccess(data);
            const latestText = latest ? new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short'}).format(latest) : 'Sem acesso no per\u00edodo';
            const row = button.closest('tr');
            const sourceTbody = button.closest('tbody');
            if (sourceTbody === tbodyAcesso) {
                const latestCell = row?.children[1];
                if (latestCell) latestCell.textContent = latestText;
                updateAccessRowLevel(row, latest);
            } else if (sourceTbody === tbodyImplanteValida) {
                const latestCell = row?.children[3];
                if (latestCell) latestCell.textContent = latestText;
                updateAccessRowLevel(row, latest);
            }
            acessosAtualizados.set(String(button.dataset.idApi), latest);
            atualizarDashboardUso();
            const utilizationRecord = data.utilizacao_mesa && typeof data.utilizacao_mesa === 'object' ? data.utilizacao_mesa : {};
            const clienteDetalhes = detalhesPorClienteAtual.get(String(button.dataset.idApi)) || {};
            const formatLastUse = value => {
                if (value === null || value === undefined || value === '') return '-';
                const text = String(value).trim();
                const brazilianDate = text.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/);
                let date;
                if (brazilianDate) {
                    date = new Date(
                        Number(brazilianDate[3]),
                        Number(brazilianDate[2]) - 1,
                        Number(brazilianDate[1]),
                        Number(brazilianDate[4] || 0),
                        Number(brazilianDate[5] || 0),
                        Number(brazilianDate[6] || 0)
                    );
                    if (date.getFullYear() !== Number(brazilianDate[3]) || date.getMonth() !== Number(brazilianDate[2]) - 1 || date.getDate() !== Number(brazilianDate[1])) return text;
                } else {
                    date = new Date(text);
                }
                if (Number.isNaN(date.getTime())) return text;
                const options = /\d{1,2}:\d{2}/.test(text)
                    ? {dateStyle:'short',timeStyle:'short'}
                    : {dateStyle:'short'};
                return new Intl.DateTimeFormat('pt-BR', options).format(date);
            };
            const registrosDiarios = Array.isArray(data.diario) ? data.diario : [];
            const parseDia = value => {
                const match = String(value ?? '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
                if (!match) return null;
                const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
                return date.getFullYear() === Number(match[1]) && date.getMonth() === Number(match[2]) - 1 && date.getDate() === Number(match[3])
                    ? date
                    : null;
            };
            const chaveDia = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
            const diarioPorDia = new Map();
            registrosDiarios.forEach(registro => {
                const date = parseDia(registro.DIA ?? registro.dia);
                if (!date) return;
                diarioPorDia.set(chaveDia(date), {
                    pageviews: Math.max(0, Number(registro.PAGEVIEWS ?? registro.pageviews) || 0),
                    usuarios: Math.max(0, Number(registro.USUARIOS ?? registro.usuarios) || 0)
                });
            });
            const hoje = new Date();
            hoje.setHours(0, 0, 0, 0);
            const diasTendencia = Array.from({length:14}, (_, index) => {
                const date = new Date(hoje);
                date.setDate(hoje.getDate() - 14 + index);
                const valores = diarioPorDia.get(chaveDia(date)) || {};
                return {date, pageviews:valores.pageviews || 0, usuarios:valores.usuarios || 0};
            });
            const formatarValorTendencia = (key, value) => key === 'pageviews'
                ? Math.round(value).toLocaleString('pt-BR')
                : `${value.toLocaleString('pt-BR', {maximumFractionDigits:1})}/dia`;
            const renderTendencia = (key, label) => {
                const anteriores = diasTendencia.slice(0, 7);
                const recentes = diasTendencia.slice(7);
                const totalAnterior = anteriores.reduce((total, dia) => total + dia[key], 0);
                const totalRecente = recentes.reduce((total, dia) => total + dia[key], 0);
                const valorAnterior = key === 'usuarios' ? totalAnterior / 7 : totalAnterior;
                const valorRecente = key === 'usuarios' ? totalRecente / 7 : totalRecente;
                const delta = valorAnterior > 0 ? ((valorRecente - valorAnterior) / valorAnterior) * 100 : null;
                const deltaLabel = delta === null
                    ? (valorRecente > 0 ? 'Novo uso' : '0%')
                    : `${delta > 0 ? '+' : ''}${delta.toLocaleString('pt-BR', {maximumFractionDigits:0})}%`;
                const deltaClass = delta === null ? (valorRecente > 0 ? 'is-up' : '') : (delta > 0 ? 'is-up' : (delta < 0 ? 'is-down' : ''));
                const comparacao = valorAnterior === 0
                    ? (valorRecente > 0 ? 'sem atividade no período anterior' : 'sem atividade nos períodos')
                    : `vs. ${formatarValorTendencia(key, valorAnterior)} no período anterior`;
                const maximo = Math.max(0, ...diasTendencia.map(dia => dia[key]));
                const barras = diasTendencia.map((dia, index) => {
                    const valor = dia[key];
                    const altura = maximo > 0 && valor > 0 ? Math.max(4, valor / maximo * 100) : 0;
                    const dataLabel = new Intl.DateTimeFormat('pt-BR', {dateStyle:'medium'}).format(dia.date);
                    const periodo = index < 7 ? 'período anterior' : 'período recente';
                    const aria = `${dataLabel}, ${periodo}: ${formatarValorTendencia(key, valor)}`;
                    return `<span class="gp-usage-trend-day${index >= 7 ? ' is-current' : ''}" title="${safe(aria)}"><span class="gp-usage-trend-track"><i class="gp-usage-trend-bar" style="height:${altura}%"></i></span><small>${dia.date.getDate()}</small></span>`;
                }).join('');
                const inicio = new Intl.DateTimeFormat('pt-BR', {dateStyle:'short'}).format(diasTendencia[0].date);
                const fim = new Intl.DateTimeFormat('pt-BR', {dateStyle:'short'}).format(diasTendencia[13].date);
                return `<div class="gp-usage-trend-metric"><div class="gp-usage-trend-heading"><div><span class="gp-usage-trend-name">${safe(label)}</span><strong class="gp-usage-trend-total">${formatarValorTendencia(key, valorRecente)} nos últimos 7 dias completos</strong></div><span class="gp-usage-trend-change ${deltaClass}">${deltaLabel}<small>${safe(comparacao)}</small></span></div><div class="gp-usage-trend-bars" role="img" aria-label="${safe(`${label} por dia, de ${inicio} a ${fim}`)}">${barras}</div></div>`;
            };
            const trendPanel = `<section class="gp-usage-panel" aria-label="Tendência de uso"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi bi-graph-up"></i></span><h6 class="gp-usage-panel-title">Tendência de uso</h6></div>${diarioPorDia.size
                ? `<div class="gp-usage-trend">${renderTendencia('pageviews', 'Pageviews')}${renderTendencia('usuarios', 'Usuários ativos por dia')}<div class="gp-usage-trend-legend"><span><i></i>7 dias anteriores</span><span><i class="is-current"></i>Últimos 7 dias completos</span></div></div>`
                : '<p class="small text-muted mb-0">Histórico diário indisponível nesta consulta.</p>'}</section>`;
            const ambiente = [
                ['Versão', clienteDetalhes.VERSAO],
                ['Servidor', clienteDetalhes.SERVIDOR],
                ['Plano', clienteDetalhes.PLANO],
                ['Licenças GestãoPro', clienteDetalhes.NUMLIC_GPT ?? clienteDetalhes.NUMLIC],
                ['Início da implantação', clienteDetalhes.DATA_INICIO],
                ['Última atualização', clienteDetalhes.DATA_ATUALIZACAO],
                ['Último treinamento', clienteDetalhes.ULTIMO_TREINAMENTO]
            ].filter(([, value]) => value !== null && value !== undefined && String(value).trim() !== '');
            const ambientePanel = ambiente.length
                ? `<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi bi-pc-display"></i></span><h6 class="gp-usage-panel-title">Ambiente e implantação</h6></div><div class="gp-usage-metrics">${ambiente.map(([label, value]) => {
                    const formatado = /^(Início da implantação|Última atualização|Último treinamento)$/.test(label) ? formatLastUse(value) : value;
                    return `<article class="gp-usage-card"><span class="gp-usage-card-copy"><small class="gp-usage-card-label">${safe(label)}</small><strong class="gp-usage-card-value">${safe(formatado)}</strong></span></article>`;
                }).join('')}</div></section>`
                : '';
            const formatMonthCount = value => {
                if (value === null || value === undefined || value === '') return '-';
                const text = String(value).trim();
                if (!/^-?\d+(?:[.,]\d+)?$/.test(text)) return text;
                return Number(text.replace(',', '.')).toLocaleString('pt-BR');
            };
            const renderUsageGroup = (key, title, labels, icon) => {
                const metrics = utilizationRecord[key];
                if (!metrics || typeof metrics !== 'object' || Array.isArray(metrics)) return '';
                const cards = Object.entries(metrics).map(([metric, value]) => {
                    const label = labels[metric] || metric;
                    const formattedValue = key === 'mes' ? formatMonthCount(value) : formatLastUse(value);
                    return `<article class="gp-usage-card"><span class="gp-usage-card-icon"><i class="bi ${icon}"></i></span><span class="gp-usage-card-copy"><small class="gp-usage-card-label">${safe(label)}</small><strong class="gp-usage-card-value">${safe(formattedValue)}</strong></span></article>`;
                }).join('');
                return cards ? `<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi ${icon}"></i></span><h6 class="gp-usage-panel-title">${title}</h6></div><div class="gp-usage-metrics">${cards}</div></section>` : '';
            };
            const lastUsage = renderUsageGroup('ultimas', '\u00daltimas movimenta\u00e7\u00f5es', {
                clientes:'Clientes', fornecedores:'Fornecedores', nfs:'Notas fiscais', orcamentos:'Or\u00e7amentos',
                pagar:'Contas a pagar', pedidos:'Pedidos', produtos:'Produtos', receber:'Contas a receber'
            }, 'bi-clock-history');
            const monthUsage = renderUsageGroup('mes', 'Resumo do m\u00eas', {
                financeiro:'Financeiro', nfs:'Notas fiscais', orcamentos:'Or\u00e7amentos', pedidos:'Pedidos'
            }, 'bi-calendar-month');
            const cards = [['\u00daltimo acesso',latestText,'bi-clock-history'],['Logins',countLabel(summary.LOGINS),'bi-box-arrow-in-right'],['Usu\u00e1rios',countLabel(summary.USUARIOS ?? (users.length || null)),'bi-people']];
            const moduleRows = modules.map(item=>`<tr><td>${safe(item.APP||item.MODULO)}</td><td>${safe(item.PAGEVIEWS||0)}</td><td>${safe(item.ULTIMO||item.ultimoAcesso)}</td></tr>`).join('');
            const userRows = users.map(item=>`<tr><td>${safe(item.USUARIO||item.LOGIN||item.NOME)}</td><td>${safe(item.PAGEVIEWS||0)}</td><td>${safe(item.LOGINS||0)}</td><td>${safe(item.ULTIMO||item.ultimoAcesso)}</td></tr>`).join('');
            const detailSections = `${moduleRows?`<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi bi-grid-3x3-gap"></i></span><h6 class="gp-usage-panel-title">Uso por m\u00f3dulo</h6></div><div class="gp-usage-table-wrap"><table class="table gp-usage-table"><thead><tr><th>M\u00f3dulo</th><th>Pageviews</th><th>\u00daltimo acesso</th></tr></thead><tbody>${moduleRows}</tbody></table></div></section>`:''}${userRows?`<section class="gp-usage-panel"><div class="gp-usage-panel-head"><span class="gp-usage-panel-icon"><i class="bi bi-people"></i></span><h6 class="gp-usage-panel-title">Usu\u00e1rios</h6></div><div class="gp-usage-table-wrap"><table class="table gp-usage-table"><thead><tr><th>Usu\u00e1rio</th><th>Pageviews</th><th>Logins</th><th>\u00daltimo acesso</th></tr></thead><tbody>${userRows}</tbody></table></div></section>`:''}`;
            body.innerHTML = `<div class="gp-usage-toolbar"><div><span class="gp-usage-section-kicker">Resumo do cliente</span><h6 class="gp-usage-section-title">Atividade e utiliza\u00e7\u00e3o</h6></div><span class="gp-usage-period"><i class="bi bi-calendar3"></i> \u00daltimos 30 dias</span></div>
                <div class="gp-usage-kpis">${cards.map(([label,value,icon])=>`<article class="gp-usage-card"><span class="gp-usage-card-icon"><i class="bi ${icon}"></i></span><span class="gp-usage-card-copy"><small class="gp-usage-card-label">${label}</small><strong class="gp-usage-card-value">${safe(value)}</strong></span></article>`).join('')}</div>
                ${trendPanel}${ambientePanel}${lastUsage}${monthUsage}${detailSections}
                <details class="gp-usage-raw"><summary><i class="bi bi-braces me-1"></i> Ver resposta completa da API</summary><pre>${esc(JSON.stringify(data,null,2))}</pre></details>`;
        } catch (error) {
            body.innerHTML = `<div class="gp-usage-state is-error"><span class="gp-usage-state-icon"><i class="bi bi-exclamation-triangle"></i></span><strong>N\u00e3o foi poss\u00edvel carregar o uso</strong><span>${esc(error.message || 'Tente novamente em instantes.')}</span></div>`;
        }
    }));
    async function carregarImplantesValida(forcar = false, somenteCache = false) {
        if (carregandoImplantes) return promessaImplantesValida;
        if (!forcar && implantacoesCarregadas) return;
        statusImplanteValida.textContent = somenteCache ? 'Carregando última leitura salva…' : 'Carregando clientes com validação...';
        tbodyImplanteValida.innerHTML = '<tr><td colspan="6" class="text-center py-4"><span class="spinner-border spinner-border-sm text-primary me-2" role="status"></span>Carregando dados...</td></tr>';
        carregandoImplantes = true;
        if (btnAtualizarImplanteValida) btnAtualizarImplanteValida.disabled = true;
        promessaImplantesValida = (async () => {
            try {
                const parametros = new URLSearchParams({endpoint:'implantacoes'});
                if (forcar) parametros.set('forcar', '1');
                if (somenteCache) parametros.set('somente_cache', '1');
                const response = await fetch(`api_gestaopro_bridge.php?${parametros.toString()}`, {cache:'no-store',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});
                const json = await response.json();
                if (!response.ok || !json.sucesso) {
                    const erro = new Error(json.erro || 'Não foi possível carregar os dados de implantação.');
                    erro.status = response.status;
                    throw erro;
                }
                const ID_RESPONSAVEL_VALIDACAO = 53;
                const clientes = Array.isArray(json.dados?.clientes) ? json.dados.clientes : [];
                const clientesValidacao = clientes
                    .filter(c => {
                        const statusImp = String(c.STATUS_IMPLANTACAO || c.status || '').trim().toUpperCase();
                        const idResponsavel = Number(c.ID_RESPONSAVEL ?? c.id_responsavel ?? c.ID_VENDEDOR2 ?? c.id_vendedor2);
                        return statusImp === 'VALIDACAO' && idResponsavel === ID_RESPONSAVEL_VALIDACAO;
                    })
                    .sort((a, b) => String(a.FANTASIA || a.RAZAOSOCIAL || a.fantasia || '').localeCompare(String(b.FANTASIA || b.RAZAOSOCIAL || b.fantasia || ''), 'pt-BR'));
                idsClientesValidacao = new Set(
                    clientesValidacao
                        .map(c => String(c.ID_CLIENTE || c.ID_CLIENTE_API || c.id_cliente_api || '').trim())
                        .filter(Boolean)
                );
                implantacoesCarregadas = true;
                if (forcar && acompanhamentosCarregados) {
                    acompanhamentosCarregados = false;
                }
                if (clientesValidacao.length === 0) {
                    tbodyImplanteValida.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Nenhum cliente com status de validação encontrado.</td></tr>';
                    statusImplanteValida.textContent = `Nenhum cliente com status de validação · ${json.origem === 'cache' ? 'cache' : 'API'}${json.gerado_em ? ` · ${json.gerado_em}` : ''}`;
                    return;
                }
                const usoPorId = new Map(clientesUsoAtual.map(u => [String(u.id_cliente_api || ''), u]));
                tbodyImplanteValida.innerHTML = clientesValidacao.map(cliente => {
                    const fantasia = cliente.FANTASIA || cliente.RAZAOSOCIAL || cliente.fantasia || 'Cliente';
                    const idApi = String(cliente.ID_CLIENTE || cliente.ID_CLIENTE_API || cliente.id_cliente_api || '').trim();
                    const statusImp = String(cliente.STATUS_IMPLANTACAO || cliente.status || 'VALIDACAO').trim();
                    const usoCliente = idApi ? usoPorId.get(idApi) : null;
                    const ultimoAcessoData = usoCliente
                        ? (acessosAtualizados.has(idApi) ? acessosAtualizados.get(idApi) : lastAccess(usoCliente.dados))
                        : null;
                    const ultimoAcessoTexto = usoCliente
                        ? formatLastAccess(ultimoAcessoData)
                        : 'Não monitorado localmente';
                    const rowClass = usoCliente ? accessRowLevel(ultimoAcessoData) : '';
                    const situacoes = [];
                    if (usoCliente) {
                        const classificacao = situacaoCliente(usoCliente);
                        if (classificacao.dduBloqueado) situacoes.push({label:'Sistema bloqueado', className:'uso-situacao-bloqueado', icon:'bi-lock-fill'});
                        if (classificacao.continuidadeInterrompida) situacoes.push({label:'Continuidade interrompida', className:'uso-situacao-interrompida', icon:'bi-pause-circle-fill'});
                        if (classificacao.financeiroAtrasado) situacoes.push({label:'Financeiro atrasado', className:'uso-situacao-financeiro', icon:'bi-receipt'});
                    } else if (cliente.DDU !== null && cliente.DDU !== undefined && String(cliente.DDU).trim() !== '' && Number(cliente.DDU) === -1) {
                        situacoes.push({label:'Sistema bloqueado', className:'uso-situacao-bloqueado', icon:'bi-lock-fill'});
                    }
                    if (!situacoes.length) situacoes.push({label:'Normal', className:'uso-situacao-normal', icon:'bi-check-circle-fill'});
                    const situacaoBadge = `<div class="d-flex flex-wrap gap-1">${situacoes.map(s => `<span class="uso-situacao-badge ${s.className}"><i class="bi ${s.icon}"></i>${esc(s.label)}</span>`).join('')}</div>`;
                    const acoesHtml = /^\d+$/.test(idApi)
                        ? `<div class="d-flex flex-wrap gap-1">
                            <a class="btn btn-sm btn-outline-success" href="https://interno.gestaopro.srv.br/?cliente=${encodeURIComponent(idApi)}&aba=implantacao" target="_blank" rel="noopener noreferrer" title="Abrir no GestãoPro"><i class="bi bi-box-arrow-up-right me-1"></i>Abrir</a>
                            <button type="button" class="btn btn-sm btn-outline-primary btn-detalhes-uso" data-id-api="${esc(idApi)}" data-cliente="${esc(fantasia)}"><i class="bi bi-activity me-1"></i>Uso</button>
                        </div>`
                        : '<span class="text-muted">-</span>';
                    return `<tr class="${rowClass}"><td class="px-4 fw-semibold">${esc(fantasia)}</td><td>${esc(idApi || '-')}</td><td><span class="uso-situacao-badge uso-situacao-interrompida"><i class="bi bi-check-square"></i>${esc(statusImp)}</span></td><td>${esc(ultimoAcessoTexto)}</td><td>${situacaoBadge}</td><td>${acoesHtml}</td></tr>`;
                }).join('');
                statusImplanteValida.textContent = `Clientes com validação · ${clientesValidacao.length.toLocaleString('pt-BR')} · ${json.origem === 'cache' ? 'cache' : 'API'}${json.gerado_em ? ` · ${json.gerado_em}` : ''}`;
            } catch (error) {
                if (somenteCache && error.status === 404) {
                    statusImplanteValida.textContent = 'Ainda não há uma consulta salva. Clique em Atualizar para buscar os dados.';
                    tbodyImplanteValida.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Nenhum resultado em cache.</td></tr>';
                } else {
                    statusImplanteValida.textContent = error.message || 'Falha ao carregar os clientes com validação.';
                    tbodyImplanteValida.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Não foi possível carregar os clientes com validação. Tente atualizar novamente.</td></tr>';
                }
            } finally {
                carregandoImplantes = false;
                promessaImplantesValida = null;
                if (btnAtualizarImplanteValida) btnAtualizarImplanteValida.disabled = false;
            }
        })();
        return promessaImplantesValida;
    }
    document.getElementById('aba-implantacao-valida-tab').addEventListener('shown.bs.tab', () => carregarImplantesValida());
    if (btnAtualizarImplanteValida) {
        btnAtualizarImplanteValida.addEventListener('click', () => carregarImplantesValida(true, false));
    }
    carregar(false, true);
})();
</script>
<?php require_once __DIR__ . '/footer.php'; ?>
