<?php 
require_once 'config.php';
require_once 'header.php'; 

// Buscar mapeamento de clientes
$stmt_map = $pdo->query("SELECT id_cliente, id_cliente_api, servidor FROM clientes WHERE id_cliente_api IS NOT NULL AND id_cliente_api != ''");
    $mapa_clientes_local = [];
    $mapa_servidor_local = [];
    while ($row_map = $stmt_map->fetch(PDO::FETCH_ASSOC)) {
        $mapa_clientes_local[$row_map['id_cliente_api']] = $row_map['id_cliente'];
        $mapa_servidor_local[$row_map['id_cliente_api']] = $row_map['servidor'];
    }

?>
<div class="container-fluid px-0">

<!-- HEADER -->
<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h1 class="mb-1" style="font-size:1.6rem;">
            <i class="bi bi-headset me-2" style="color:var(--danger)"></i>Chamados de Suporte
        </h1>
        <p class="mb-0" style="color:var(--text-muted);font-size:.85rem;" id="subtitulo-api">
            Leitura em tempo real de <strong>interno.gestaopro.srv.br/api/mesa?usuario=53&secoes=chamados,clientes</strong>
        </p>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <div class="btn-group btn-group-sm p-1 rounded-3" style="background:var(--bg-body); border:1px solid var(--border-color);" role="group" id="btn-group-fonte">
            <button type="button" class="btn btn-sm btn-primary fw-bold" id="btn-fonte-mesa" data-fonte="mesa" title="Carregar chamados da Mesa de Trabalho (Vinicius #53)">
                <i class="bi bi-kanban me-1"></i> Mesa (#53)
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary fw-bold" id="btn-fonte-geral" data-fonte="chamados" title="Carregar todos os chamados da API Geral">
                <i class="bi bi-globe me-1"></i> Todos (/api/chamados)
            </button>
        </div>
        <a href="chamados_acumulados.php" class="btn btn-success btn-sm fw-bold">
            <i class="bi bi-inbox"></i> Acumulados
        </a>
        <span id="badge-origem" class="badge rounded-pill" style="font-size:.75rem;background:var(--primary-light);color:var(--primary)">—</span>
        <span id="badge-hora" style="font-size:.75rem;color:var(--text-muted)"></span>
        <button id="btn-refresh" class="btn btn-primary btn-sm">
            <i class="bi bi-arrow-clockwise" id="ico-refresh"></i> Atualizar
        </button>
    </div>
</div>

<!-- KPIs -->
<div class="row g-3 mb-4">
    <?php
    $kpis = [
        ['id'=>'kpi-aguard-dev',          'label'=>'Aguard. Desenvolvimento','icon'=>'bi-code-slash',          'color'=>'warning'],
        ['id'=>'kpi-aguard-testes',       'label'=>'Aguardando Testes',     'icon'=>'bi-check2-circle',      'color'=>'success'],
        ['id'=>'kpi-aguard-autorizacao',  'label'=>'Aguardando Autorização','icon'=>'bi-hourglass-split',    'color'=>'danger'],
        ['id'=>'kpi-aguard-fila',         'label'=>'Aguardando Fila',      'icon'=>'bi-list-check',         'color'=>'primary'],
    ];
    foreach ($kpis as $k): ?>
    <div class="col-6 col-md-3">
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
                <input type="text" id="filtro-busca" class="form-control form-control-sm" placeholder="🔍  Buscar cliente, responsável, descrição...">
            </div>
            <div class="col-md-2">
                <div class="dropdown">
                    <button class="form-select form-select-sm dropdown-toggle w-100 text-start d-flex justify-content-between align-items-center" type="button" id="filtro-status-btn" data-bs-toggle="dropdown" aria-expanded="false">
                        <span id="filtro-status-label" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Todos os status</span>
                    </button>
                    <ul class="dropdown-menu w-100 shadow-sm p-2" aria-labelledby="filtro-status-btn" style="border-radius: var(--radius-md); border-color: var(--border-color); font-size: 0.9rem; max-height: 300px; overflow-y: auto;" id="filtro-status-menu">
                        <!-- Gerado via JS -->
                    </ul>
                </div>
            </div>
            <div class="col-md-2">
                <div class="dropdown">
                    <button class="form-select form-select-sm dropdown-toggle w-100 text-start d-flex justify-content-between align-items-center" type="button" id="filtro-tipo-btn" data-bs-toggle="dropdown" aria-expanded="false">
                        <span id="filtro-tipo-label" style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">Todos os tipos</span>
                    </button>
                    <ul class="dropdown-menu w-100 shadow-sm p-2" aria-labelledby="filtro-tipo-btn" style="border-radius: var(--radius-md); border-color: var(--border-color); font-size: 0.9rem; max-height: 300px; overflow-y: auto;" id="filtro-tipo-menu">
                        <!-- Gerado via JS -->
                    </ul>
                </div>
            </div>
            <div class="col-md-2">
                <select id="filtro-responsavel" class="form-select form-select-sm">
                    <option value="">Todos os responsáveis</option>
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
            <div class="spinner-border" style="color:var(--danger)" role="status"></div>
            <p id="msg-carregando" class="mt-3 mb-0" style="color:var(--text-muted)">Carregando chamados...</p>
        </div>
        <div id="estado-erro" class="d-none text-center py-5">
            <i class="bi bi-exclamation-triangle-fill" style="font-size:2.5rem;color:var(--danger)"></i>
            <p class="mt-3 mb-1 fw-bold">Não foi possível carregar os chamados</p>
            <p id="msg-erro" style="color:var(--text-muted);font-size:.85rem"></p>
        </div>
        <div id="wrapper-tabela" class="d-none">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr style="background:var(--bg-body);font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted)">
                            <th class="px-4 py-3 sortable" data-col="ID">#ID</th>
                            <th class="py-3 sortable" data-col="FANTASIA">Cliente</th>
                            <th class="py-3 sortable" data-col="CHAMADO_STATUS">Status</th>
                            <th class="py-3 sortable" data-col="SERVIDOR">SRV</th>
                            <th class="py-3 sortable" data-col="DESCRICAO">Descrição</th>
                            <th class="py-3 sortable" data-col="TIPOACOMP">Tipo</th>
                            <th class="py-3 sortable" data-col="DATAPREV_RETORNO">Prev. Retorno</th>
                            <th class="py-3 text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-chamados"></tbody>
                </table>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-3 border-top">
                <div class="d-flex align-items-center gap-2">
                    <label for="tamanho-pagina" class="small text-muted mb-0">Por página</label>
                    <select id="tamanho-pagina" class="form-select form-select-sm" style="width:auto">
                        <option value="25">25</option>
                        <option value="50" selected>50</option>
                        <option value="100">100</option>
                    </select>
                    <span id="lbl-paginacao" class="small text-muted"></span>
                </div>
                <nav aria-label="Paginação dos chamados">
                    <ul id="controles-paginacao" class="pagination pagination-sm mb-0"></ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-descricao-chamado" tabindex="-1" aria-labelledby="modal-descricao-titulo" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-descricao-titulo">Descrição do chamado</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div id="modal-descricao-texto" class="descricao-modal-texto"></div>
            </div>
        </div>
    </div>
</div>

</div>

<style>
.sortable{cursor:pointer;user-select:none}.sortable:hover{color:var(--primary)!important}
.descricao-chamado{font-size:.82rem;min-width:260px;max-width:360px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.descricao-resumo{display:inline-block;max-width:calc(100% - 34px);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:middle}
.btn-ver-descricao{width:28px;height:28px;padding:0!important;flex:0 0 28px}
.descricao-modal-texto{white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word;line-height:1.55;color:var(--text-dark)}
.badge-ch{font-size:.68rem;font-weight:700;padding:3px 9px;border-radius:20px;letter-spacing:.03em;white-space:nowrap}
.peso-chip{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:8px;font-weight:700;font-size:.8rem}
.btn-action {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 0.3rem !important;
    height: 28px !important;
    padding: 0 0.55rem !important;
    font-size: 0.72rem !important;
    line-height: 1 !important;
    white-space: nowrap !important;
    vertical-align: middle !important;
}
.btn-action-icon {
    width: 28px !important;
    padding: 0 !important;
}
.btn-action i {
    font-size: 0.85rem;
    line-height: 1;
}
.table tbody tr.linha-atrasada > td {
    background-color: rgba(239, 68, 68, 0.08) !important;
    border-top-color: rgba(185, 28, 28, 0.22) !important;
    border-bottom-color: rgba(185, 28, 28, 0.22) !important;
}
.table tbody tr.linha-hoje > td {
    background-color: rgba(16, 185, 129, 0.08) !important;
    border-top-color: rgba(4, 120, 87, 0.22) !important;
    border-bottom-color: rgba(4, 120, 87, 0.22) !important;
}
.table tbody tr.linha-atrasada > td:first-child {
    border-left: 4px solid #b91c1c !important;
}
.table tbody tr.linha-hoje > td:first-child {
    border-left: 4px solid #047857 !important;
}
.table tbody tr.linha-atrasada > td.retorno-cell {
    color: #b91c1c !important;
    font-weight: 700;
}
.table tbody tr.linha-hoje > td.retorno-cell {
    color: #047857 !important;
    font-weight: 700;
}
.table tbody tr.linha-atrasada > td.retorno-cell span,
.table tbody tr.linha-atrasada > td.retorno-cell div,
.table tbody tr.linha-hoje > td.retorno-cell span,
.table tbody tr.linha-hoje > td.retorno-cell div {
    color: inherit !important;
}
[data-theme="dark"] .table tbody tr.linha-atrasada > td.retorno-cell {
    color: #fca5a5 !important;
}
[data-theme="dark"] .table tbody tr.linha-hoje > td.retorno-cell {
    color: #6ee7b7 !important;
}
</style>

<script>
const MAPA_CLIENTES_LOCAL = <?php echo json_encode($mapa_clientes_local); ?>;
    const MAPA_SERVIDOR_LOCAL = <?php echo json_encode($mapa_servidor_local); ?>;

(function(){
    let todos=[], sortCol='DATAPREV_RETORNO', sortAsc=true, paginaAtual=1, tamanhoPagina=50;

    function parseDateOnly(iso){
        if(!iso) return null;
        const s = String(iso).split('T')[0].split(' ')[0];
        let m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if(m) return new Date(parseInt(m[1],10), parseInt(m[2],10)-1, parseInt(m[3],10));
        m = s.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if(m) return new Date(parseInt(m[3],10), parseInt(m[2],10)-1, parseInt(m[1],10));
        // fallback
        const d = new Date(iso);
        if(Number.isNaN(d.getTime())) return null;
        return new Date(d.getFullYear(), d.getMonth(), d.getDate());
    }

    function fmtData(iso){
        if(!iso) return '<span style="color:var(--text-muted)">—</span>';
        const d = parseDateOnly(iso);
        if(!d) return '<span style="color:var(--text-muted)">—</span>';
        return d.toLocaleDateString('pt-BR');
    }

    function fmtDataTexto(iso){
        if(iso) return fmtData(iso);
        const semPrevisaoDesenvolvimento = todos.filter(r => r.CHAMADO_STATUS === 'Em Desenvolvimento' && !r.DATAPREV_RETORNO).length;
        if(semPrevisaoDesenvolvimento > 3) return 'Mais de 3 chamados em desenvolvimento, sem previsão de retorno';
        return 'Sem previsão de retorno';
    }

    function getRetornoDataStatus(iso){
        if(!iso) return null;
        const retorno = parseDateOnly(iso);
        if(!retorno) return null;
        const hoje = new Date(); hoje.setHours(0,0,0,0);
        const amanha = new Date(hoje); amanha.setDate(hoje.getDate() + 1);
        if(retorno.getTime() === hoje.getTime()) return {label:'Hoje', color:'var(--success)', bg:'var(--success-light)'};
        if(retorno.getTime() === amanha.getTime()) return {label:'Amanhã', color:'var(--warning)', bg:'var(--warning-light)'};
        return null;
    }

    function isRetornoAtrasado(iso){
        if(!iso) return false;
        const retorno = parseDateOnly(iso);
        if(!retorno) return false;
        const hoje = new Date(); hoje.setHours(0,0,0,0);
        return retorno.getTime() < hoje.getTime();
    }

    const STATUS_COR = {
        'Aguardando Desenvolvimento': ['var(--warning-light)','var(--warning)'],
        'Em Desenvolvimento':          ['var(--info-light)',   'var(--info)'],
        'Aguardando Cliente':          ['var(--purple-light)', 'var(--purple)'],
        'Aguardando Suporte':          ['var(--purple-light)', 'var(--purple)'],
        'Aguardando Testes':           ['var(--success-light)','var(--success)'],
        'Aguardando Autorização':      ['rgba(239, 68, 68, 0.12)','var(--danger)'],
        'Aguardando Fila':             ['var(--primary-light)','var(--primary)'],
        'Enviado Atualização':         ['var(--primary-light)','var(--primary)'],
        'Resolvido':                   ['var(--success-light)','var(--success)'],
        'Cancelado':                   ['#f1f5f9',             'var(--text-muted)'],
    };

    function normalizarStatus(status){
        if(!status && status !== 0) return '';
        const valor = String(status).trim();
        if(!valor) return '';

        const mapa = {
            'aguardando desenvolvimento': 'Aguardando Desenvolvimento',
            'em desenvolvimento': 'Em Desenvolvimento',
            'aguardando cliente': 'Aguardando Cliente',
            'aguardando suporte': 'Aguardando Suporte',
            'aguardando testes': 'Aguardando Testes',
            'aguardando autorizacao': 'Aguardando Autorização',
            'aguardando autorização': 'Aguardando Autorização',
            'aguardando fila': 'Aguardando Fila',
            'enviado atualizacao': 'Enviado Atualização',
            'enviado atualização': 'Enviado Atualização',
            'enviado atualização': 'Enviado Atualização',
            'enviado atualizaçao': 'Enviado Atualização',
            'resolvido': 'Resolvido',
            'cancelado': 'Cancelado'
        };

        const chave = valor.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        return mapa[chave] || valor;
    }

    function badgeStatus(s){
        if(!s) return '—';
        const statusNormalizado = normalizarStatus(s);
        const [bg,fg] = STATUS_COR[statusNormalizado] || ['var(--primary-light)','var(--primary)'];
        return `<span class="badge-ch" style="background:${bg};color:${fg}">${statusNormalizado}</span>`;
    }

    function escapeHtmlAttribute(text){
        return String(text||'')
            .replace(/&/g,'&amp;')
            .replace(/"/g,'&quot;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;')
            .replace(/\r?\n/g,'&#13;&#10;');
    }

    function escapeHtml(text){
        return String(text||'')
            .replace(/&/g,'&amp;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;')
            .replace(/'/g,'&#039;');
    }

    function resumirDescricao(text, limite = 110){
        const valor = String(text || '—').replace(/\s+/g, ' ').trim();
        return valor.length > limite ? valor.slice(0, limite).trimEnd() + '...' : valor;
    }

    function criarMensagemWhatsapp(chamado){
        const usuario = chamado.CHAMADO_USUARIO || chamado.USUARIO || 'cliente';
        return `Olá, ${usuario} 👋\r\n\r\n` +
            `Chamado de Suporte nº *${chamado.ID}* — *${chamado.TIPOACOMP || 'Não informado'}* — resolvido com sucesso ✅\r\n\r\n` +
            `Para receber essa atualização, deslogue do sistema e logue novamente.\r\n\r\n` +
            `Sigo acompanhando por aqui e, se surgir qualquer novidade, pode me chamar. 🚀`;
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

    function chipPeso(v){
        const n=parseInt(v)||0;
        const cls = n>=8?'danger': n>=5?'warning':'success';
        return `<span class="peso-chip" style="background:var(--${cls}-light);color:var(--${cls})">${n}</span>`;
    }

    function populaSelect(id, valores, padrao){
        const sel=document.getElementById(id);
        sel.innerHTML = `<option value="">Todos os ${id==='filtro-responsavel'?'responsáveis':'itens'}</option>`;
        [...new Set(valores)].filter(Boolean).sort().forEach(v=>{
            const o=document.createElement('option'); o.value=v; o.textContent=v; sel.appendChild(o);
        });
        if (padrao && [...sel.options].some(o => o.value === padrao)) sel.value = padrao;
    }

    function atualizarLabelDropdown(idLabel, classeCb, textoTodos) {
        const selecionados = Array.from(document.querySelectorAll('.' + classeCb + ':checked'));
        const btnLabel = document.getElementById(idLabel);
        if (selecionados.length === 0) {
            btnLabel.textContent = textoTodos;
        } else if (selecionados.length === 1) {
            btnLabel.textContent = selecionados[0].nextElementSibling.textContent;
        } else {
            btnLabel.textContent = selecionados.length + ' selecionados';
        }
    }

    function populaDropdownCheckboxes(idMenu, idLabel, classeCb, valores, padroes, textoTodos) {
        const menu = document.getElementById(idMenu);
        menu.innerHTML = '';
        [...new Set(valores)].filter(Boolean).sort().forEach((v, i) => {
            const isChecked = padroes.includes(v) ? 'checked' : '';
            const chkId = idMenu + '-chk-' + i;
            const li = document.createElement('li');
            li.innerHTML = `
                <div class="form-check mb-1">
                    <input class="form-check-input ${classeCb}" type="checkbox" value="${v}" id="${chkId}" ${isChecked}>
                    <label class="form-check-label w-100" for="${chkId}" style="cursor:pointer;">${v}</label>
                </div>
            `;
            menu.appendChild(li);
        });
        
        document.querySelectorAll('.' + classeCb).forEach(cb => {
            cb.addEventListener('change', function() {
                atualizarLabelDropdown(idLabel, classeCb, textoTodos);
                aplicarFiltros();
            });
        });
        
        atualizarLabelDropdown(idLabel, classeCb, textoTodos);
    }

    function renderTabela(lista){
        const tbody=document.getElementById('tbody-chamados');
        const totalPaginas = Math.max(1, Math.ceil(lista.length / tamanhoPagina));
        paginaAtual = Math.min(paginaAtual, totalPaginas);
        const inicio = (paginaAtual - 1) * tamanhoPagina;
        const fim = Math.min(inicio + tamanhoPagina, lista.length);
        document.getElementById('lbl-contagem').textContent=lista.length+' registro'+(lista.length!==1?'s':'');
        document.getElementById('lbl-paginacao').textContent=lista.length ? `${inicio + 1}–${fim} de ${lista.length}` : '0 registros';
        const controles = document.getElementById('controles-paginacao');
        const itemPagina = (label, pagina, disabled = false, active = false, aria = '') =>
            `<li class="page-item${disabled?' disabled':''}${active?' active':''}"><button type="button" class="page-link" data-pagina="${pagina}" ${disabled?'disabled':''}${aria?` aria-label="${aria}"`:''}>${label}</button></li>`;
        let htmlPaginacao = itemPagina('&laquo;', paginaAtual - 1, paginaAtual === 1, false, 'Página anterior');
        const primeiraPagina = Math.max(1, paginaAtual - 2);
        const ultimaPagina = Math.min(totalPaginas, primeiraPagina + 4);
        for (let pagina = primeiraPagina; pagina <= ultimaPagina; pagina++) {
            htmlPaginacao += itemPagina(pagina, pagina, false, pagina === paginaAtual);
        }
        htmlPaginacao += itemPagina('&raquo;', paginaAtual + 1, paginaAtual === totalPaginas, false, 'Próxima página');
        controles.innerHTML = htmlPaginacao;
        if(!lista.length){
            tbody.innerHTML='<tr><td colspan="8" class="text-center py-5" style="color:var(--text-muted)">Nenhum chamado encontrado.</td></tr>';
            return;
        }
            lista.sort((a,b)=>{
            const statusOrder = {
                'Enviado Atualização': 1,
                'Aguardando Testes': 2,
                'Aguardando Desenvolvimento': 3,
                'Aguardando Autorização': 4,
                'Aguardando Fila': 5,
                'Aguardando Suporte': 6
            };
            const statusA = normalizarStatus(a.CHAMADO_STATUS);
            const statusB = normalizarStatus(b.CHAMADO_STATUS);
            const wA = statusOrder[statusA] || 99;
            const wB = statusOrder[statusB] || 99;
            
            if (wA !== wB) {
                return wA - wB;
            } else if (statusA !== statusB) {
                return String(statusA).localeCompare(String(statusB), 'pt-BR');
            }

            let va=a[sortCol]??'', vb=b[sortCol]??'';
            
            if (sortCol === 'DATAPREV_RETORNO' || sortCol === 'DATA') {
                const da = va ? parseDateOnly(va) : null;
                const db = vb ? parseDateOnly(vb) : null;
                const ta = da ? da.getTime() : Infinity;
                const tb = db ? db.getTime() : Infinity;
                return sortAsc ? ta - tb : tb - ta;
            }

            if(typeof va==='number') return sortAsc?va-vb:vb-va;
            return sortAsc?String(va).localeCompare(String(vb),'pt-BR'):String(vb).localeCompare(String(va),'pt-BR');
        });
        tbody.innerHTML=lista.slice(inicio, fim).map(r=>{
            const idChamado = parseInt(r.ID);
            const rowClasses = [];
            if (isRetornoAtrasado(r.DATAPREV_RETORNO)) rowClasses.push('linha-atrasada');
            const retornoData = parseDateOnly(r.DATAPREV_RETORNO);
            const hoje = new Date(); hoje.setHours(0,0,0,0);
            if (retornoData && retornoData.getTime() === hoje.getTime()) rowClasses.push('linha-hoje');
            const rowClass = rowClasses.join(' ');
            const servidor = (r.SERVIDOR || r.SERVIDORNUVEM || MAPA_SERVIDOR_LOCAL[r.ID_CLIENTE] || '—');
            const tipoAcomp = escapeHtmlAttribute(r.TIPOACOMP || '—');
            const descricao = String(r.DESCRICAO || '—');
            const descricaoResumo = escapeHtml(resumirDescricao(descricao));
            const descricaoAttr = escapeHtmlAttribute(descricao);
            const retornoStatus = getRetornoDataStatus(r.DATAPREV_RETORNO);
            const retornoStyle = retornoStatus ? `background:${retornoStatus.bg};color:${retornoStatus.color};border-radius:8px;padding:0.45rem 0.6rem;` : '';
            const retornoBadge = retornoStatus ? `<div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:${retornoStatus.color};margin-top:.22rem">${retornoStatus.label}</div>` : '';
            const mensagemWhatsapp = criarMensagemWhatsapp(r);
            const msgAttr = escapeHtmlAttribute(mensagemWhatsapp);
            const isSalvo = window.chamadosLocais && window.chamadosLocais[idChamado] !== undefined;
            const btnSalvar = isSalvo ? 
                `<button type="button" class="btn btn-sm btn-success fw-bold shadow-sm btn-action" title="Salvo Localmente"><i class="bi bi-cloud-check"></i> SALVO</button>` :
                `<button type="button" class="btn btn-sm btn-outline-secondary fw-bold shadow-sm btn-salvar-local btn-action" data-id="${idChamado}" title="Salvar para envio"><i class="bi bi-cloud-arrow-down"></i> SALVAR</button>`;

            return `
        <tr class="${rowClass}">
            <td class="px-4 py-3" style="font-size:.78rem;font-family:monospace;color:var(--text-muted)">#${r.ID}</td>
            <td>
                <div style="font-weight:600;font-size:.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${r.FANTASIA||'—'}</div>
                <div style="font-size:.72rem;color:var(--text-muted)">${r.SERIAL||''}</div>
            </td>
            <td>${badgeStatus(r.CHAMADO_STATUS)}</td>
            <td style="font-size:.75rem;background:var(--bg-body);padding:2px 7px;border-radius:6px;white-space:nowrap">${servidor}</td>
            <td class="descricao-chamado" title="Abrir descrição completa">
                <span class="descricao-resumo">${descricaoResumo}</span>
                <button type="button" class="btn btn-sm btn-outline-primary btn-action btn-action-icon btn-ver-descricao" data-descricao="${descricaoAttr}" data-id="${idChamado}" title="Ver descrição completa" aria-label="Ver descrição completa">
                    <i class="bi bi-file-text"></i>
                </button>
            </td>
            <td style="font-size:.8rem;white-space:nowrap">${tipoAcomp}</td>
            <td class="retorno-cell" style="font-size:.82rem;${retornoStyle}">${fmtData(r.DATAPREV_RETORNO)}${retornoBadge}</td>
            <td class="text-center align-middle" style="white-space:nowrap">
                <div class="d-flex gap-1 justify-content-center align-items-center flex-nowrap">
                    ${btnSalvar}
                    <button type="button" class="btn btn-sm btn-outline-secondary fw-bold btn-action btn-copy-comprovante-link" data-id="${idChamado}" title="Gerar / copiar link do comprovante HTML">
                        <i class="bi bi-file-earmark-richtext"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success shadow-sm copy-whatsapp-message btn-action btn-action-icon" data-bs-toggle="tooltip" data-bs-title="Copiar WhatsApp" data-message="${msgAttr}" title="Copiar WhatsApp">
                        <i class="bi bi-whatsapp"></i>
                    </button>
                    <a href="https://interno.gestaopro.srv.br/chamados/${r.ID}" target="_blank" class="btn btn-sm btn-primary fw-bold shadow-sm btn-action" title="Abrir chamado">
                        <i class="bi bi-box-arrow-up-right"></i> ABRIR
                    </a>
                </div>
            </td>
        </tr>`;
        }).join('');
    }

    function aplicarFiltros(preservarPagina=false){
        if(!preservarPagina) paginaAtual=1;
        const busca=document.getElementById('filtro-busca').value.toLowerCase();
        const statusList = Array.from(document.querySelectorAll('.filtro-status-cb:checked')).map(cb => cb.value);
        const tipoList   = Array.from(document.querySelectorAll('.filtro-tipo-cb:checked')).map(cb => cb.value);
        const resp=document.getElementById('filtro-responsavel').value;

        const fil=todos.filter(r=>{
            const statusNormalizado = normalizarStatus(r.CHAMADO_STATUS);
            const txt=`${r.FANTASIA} ${r.SERIAL} ${r.DESCRICAO} ${r.RESPONSAVEL} ${r.CHAMADO_USUARIO} #${r.ID}`.toLowerCase();
            if(busca&&!txt.includes(busca)) return false;
            if(statusList.length > 0 && !statusList.includes(statusNormalizado)) return false;
            if(tipoList.length > 0 && !tipoList.includes(r.TIPOACOMP)) return false;
            if(resp&&r.RESPONSAVEL!==resp) return false;
            return true;
        });
        atualizarKPIs(fil);
        renderTabela(fil);
    }

    function atualizarKPIs(lista){
        document.getElementById('kpi-aguard-dev').textContent=lista.filter(r=>normalizarStatus(r.CHAMADO_STATUS)==='Aguardando Desenvolvimento').length;
        document.getElementById('kpi-aguard-testes').textContent=lista.filter(r=>['Aguardando Testes','Enviado Atualização'].includes(normalizarStatus(r.CHAMADO_STATUS))).length;
        document.getElementById('kpi-aguard-autorizacao').textContent=lista.filter(r=>normalizarStatus(r.CHAMADO_STATUS)==='Aguardando Autorização').length;
        document.getElementById('kpi-aguard-fila').textContent=lista.filter(r=>normalizarStatus(r.CHAMADO_STATUS)==='Aguardando Fila').length;
    }

    function getFonteAtiva() {
        return localStorage.getItem('gp_chamados_fonte') || 'mesa';
    }

    function atualizarBotoesFonte(fonte) {
        const btnMesa = document.getElementById('btn-fonte-mesa');
        const btnGeral = document.getElementById('btn-fonte-geral');
        const subtitulo = document.getElementById('subtitulo-api');

        if (fonte === 'mesa') {
            btnMesa.className = 'btn btn-sm btn-primary fw-bold';
            btnGeral.className = 'btn btn-sm btn-outline-secondary fw-bold';
            if (subtitulo) {
                subtitulo.innerHTML = 'Leitura em tempo real de <strong>interno.gestaopro.srv.br/api/mesa?usuario=53&secoes=chamados,clientes</strong>';
            }
        } else {
            btnMesa.className = 'btn btn-sm btn-outline-secondary fw-bold';
            btnGeral.className = 'btn btn-sm btn-primary fw-bold';
            if (subtitulo) {
                subtitulo.innerHTML = 'Leitura em tempo real de <strong>interno.gestaopro.srv.br/api/chamados</strong>';
            }
        }
    }

    function carregarDados(forcar){
        forcar = !!forcar;
        const fonte = getFonteAtiva();
        atualizarBotoesFonte(fonte);

        document.getElementById('estado-carregando').classList.remove('d-none');
        document.getElementById('estado-erro').classList.add('d-none');
        document.getElementById('wrapper-tabela').classList.add('d-none');
        document.getElementById('btn-refresh').disabled=true;
        document.getElementById('msg-carregando').textContent = forcar ? 'Buscando chamados da API...' : 'Carregando última leitura...';

        const urlForcar = fonte === 'mesa'
            ? 'api_gestaopro_bridge.php?endpoint=mesa&usuario=53&secoes=chamados,clientes&forcar=1'
            : 'api_gestaopro_bridge.php?endpoint=chamados&forcar=1';

        const url = forcar ? urlForcar : (fonte === 'mesa'
            ? 'api_gestaopro_bridge.php?endpoint=mesa&usuario=53&secoes=chamados,clientes&somente_cache=1'
            : 'api_gestaopro_bridge.php?endpoint=chamados&somente_cache=1');

        Promise.all([
            fetch(url).then(r=>r.json()),
            fetch('get_chamados_espelho.php').then(r=>r.json())
        ]).then(([resp, respLocais])=>{
            // Se não há cache e não estamos forçando, tenta automaticamente buscar da API
            if (!resp.sucesso && !forcar) {
                document.getElementById('msg-carregando').textContent = 'Nenhum cache encontrado. Buscando chamados da API...';
                return Promise.all([
                    fetch(urlForcar).then(r=>r.json()),
                    Promise.resolve(respLocais)
                ]);
            }
            return [[resp, respLocais]];
        }).then(resultado=>{
            // Normaliza o resultado (pode vir de cache ou da chamada forçada)
            const [resp, respLocais] = Array.isArray(resultado[0]) ? resultado[0] : resultado;
            if(!resp.sucesso) throw new Error(resp.erro||'Erro desconhecido');
            const listaChamados = resp.dados.chamados || [];
            const listaAguardandoCliente = fonte === 'mesa' && Array.isArray(resp.dados.aguardandoCliente)
                ? resp.dados.aguardandoCliente
                : [];
            const lista = [...new Map([...listaChamados, ...listaAguardandoCliente].map(chamado => [String(chamado.ID ?? JSON.stringify(chamado)), chamado])).values()];

            todos=lista;
            
            window.chamadosLocais = respLocais.sucesso ? (respLocais.dados || {}) : {};

            const statusValores = [...new Set(lista.map(r => normalizarStatus(r.CHAMADO_STATUS)).filter(Boolean))].sort();
            const statusPadrao = [];
            populaDropdownCheckboxes('filtro-status-menu', 'filtro-status-label', 'filtro-status-cb', statusValores, statusPadrao, 'Todos os status');
            populaDropdownCheckboxes('filtro-tipo-menu', 'filtro-tipo-label', 'filtro-tipo-cb', lista.map(r=>r.TIPOACOMP), [], 'Todos os tipos');
            populaSelect('filtro-responsavel', lista.map(r=>r.RESPONSAVEL), '');
            aplicarFiltros();

            const ob=document.getElementById('badge-origem');
            ob.textContent=resp.origem==='cache'?'⚡ Cache':'🌐 API';
            ob.style.background=resp.origem==='cache'?'var(--success-light)':'var(--primary-light)';
            ob.style.color=resp.origem==='cache'?'var(--success)':'var(--primary)';
            document.getElementById('badge-hora').textContent='Atualizado: '+(resp.gerado_em||'—');

            document.getElementById('estado-carregando').classList.add('d-none');
            document.getElementById('wrapper-tabela').classList.remove('d-none');
        }).catch(err=>{
            // Se o endpoint geral falhou e ainda não tentamos a Mesa, alterna automaticamente
            if (fonte === 'chamados' && !forcar) {
                console.warn('[chamados] Endpoint geral falhou, alternando para Mesa:', err.message);
                localStorage.setItem('gp_chamados_fonte', 'mesa');
                carregarDados(false);
                return;
            }
            if (fonte === 'chamados' && forcar) {
                console.warn('[chamados] Endpoint geral falhou, alternando para Mesa:', err.message);
                localStorage.setItem('gp_chamados_fonte', 'mesa');
                carregarDados(true);
                return;
            }
            document.getElementById('estado-carregando').classList.add('d-none');
            document.getElementById('estado-erro').classList.remove('d-none');
            document.getElementById('msg-erro').innerHTML = err.message;
        }).finally(()=>{
            document.getElementById('btn-refresh').disabled=false;
            document.getElementById('ico-refresh').className='bi bi-arrow-clockwise';
        });
    }

    window.alternarParaMesa = function() {
        localStorage.setItem('gp_chamados_fonte', 'mesa');
        carregarDados(true);
    };

    document.getElementById('btn-fonte-mesa').addEventListener('click', function(){
        localStorage.setItem('gp_chamados_fonte', 'mesa');
        carregarDados(false);
    });

    document.getElementById('btn-fonte-geral').addEventListener('click', function(){
        localStorage.setItem('gp_chamados_fonte', 'chamados');
        carregarDados(false);
    });

    document.getElementById('btn-refresh').addEventListener('click',function(){
        document.getElementById('ico-refresh').className='bi bi-arrow-clockwise spin';
        carregarDados(true);
    });

    document.getElementById('controles-paginacao').addEventListener('click', function(e){
        const botao = e.target.closest('[data-pagina]');
        if (!botao || botao.disabled) return;
        paginaAtual = parseInt(botao.dataset.pagina, 10) || 1;
        aplicarFiltros(true);
    });

    document.getElementById('tamanho-pagina').addEventListener('change', function(){
        tamanhoPagina=parseInt(this.value,10)||50;
        paginaAtual=1;
        aplicarFiltros();
    });

    ['filtro-busca','filtro-responsavel'].forEach(id=>{
        document.getElementById(id).addEventListener('input',aplicarFiltros);
        document.getElementById(id).addEventListener('change',aplicarFiltros);
    });

    document.getElementById('filtro-status-menu').addEventListener('click', function (e) { e.stopPropagation(); });
    document.getElementById('filtro-tipo-menu').addEventListener('click', function (e) { e.stopPropagation(); });

    document.querySelectorAll('.sortable').forEach(th=>{
        th.addEventListener('click',function(){
            const col=this.dataset.col;
            if(sortCol===col) sortAsc=!sortAsc; else{sortCol=col;sortAsc=true;}
            document.querySelectorAll('.sortable').forEach(t=>t.style.color='');
            this.style.color='var(--primary)';
            aplicarFiltros();
        });
    });

    async function obterDescricaoCompletaDoChamado(id) {
        try {
            const response = await fetch('api_gestaopro_bridge.php?endpoint=chamados&detalhe=' + encodeURIComponent(id));
            const resposta = await response.json();
            const chamado = resposta && resposta.sucesso && resposta.dados ? resposta.dados.chamado : null;
            const descricao = chamado && (chamado.DESCRICAO ?? chamado.descricao);
            if (typeof descricao === 'string' && descricao.trim() !== '') {
                return descricao;
            }
        } catch (_) {
            // Fallback para a descrição local em caso de falha na API.
        }
        return null;
    }

    function copiarTextoAreaTransferencia(text, message = 'Copiado para a área de transferência!'){
        if (!text) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(() => {
                alert(message);
            }).catch(() => {
                prompt('Copie este link manualmente:', text);
            });
            return;
        }
        prompt('Copie este link manualmente:', text);
    }

    document.addEventListener('click', async function(event){
        const btnDescricao = event.target.closest('.btn-ver-descricao');
        if (btnDescricao) {
            const modalTitulo = document.getElementById('modal-descricao-titulo');
            const modalTexto = document.getElementById('modal-descricao-texto');
            const descricaoCompleta = btnDescricao.getAttribute('data-descricao') || '—';
            const idChamado = btnDescricao.dataset.id;
            modalTitulo.textContent = 'Descrição do chamado #' + idChamado;
            modalTexto.textContent = descricaoCompleta;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-descricao-chamado')).show();
            // A lista pode trazer uma descrição resumida sem indicar que houve corte.
            // Sempre busca o registro individual para garantir o texto completo.
            fetch('api_gestaopro_bridge.php?endpoint=chamados&detalhe=' + encodeURIComponent(idChamado))
                .then(response => {
                    if (!response.ok) throw new Error('Falha ao carregar a descrição completa.');
                    return response.json();
                })
                .then(resposta => {
                    const chamado = resposta.sucesso && resposta.dados ? resposta.dados.chamado : null;
                    const descricao = chamado && (chamado.DESCRICAO ?? chamado.descricao);
                    const modalAindaMostraChamado = modalTitulo.textContent.endsWith('#' + idChamado);
                    if (typeof descricao === 'string' && descricao.trim() !== '' && modalAindaMostraChamado) {
                        modalTexto.textContent = descricao;
                    }
                })
                .catch(() => {});
            return;
        }

        const btnSalvar = event.target.closest('.btn-salvar-local');
        if (btnSalvar) {
            const id = parseInt(btnSalvar.dataset.id);
            const chamado = todos.find(c => c.ID == id);
            if (!chamado) return;

            btnSalvar.disabled = true;
            btnSalvar.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';

            try {
                const descricaoCompleta = await obterDescricaoCompletaDoChamado(id);
                const payload = {
                    id: chamado.ID,
                    id_cliente: chamado.ID_CLIENTE,
                    fantasia: chamado.FANTASIA || chamado.RAZAOSOCIAL,
                    status: chamado.CHAMADO_STATUS,
                    tipo: chamado.TIPOACOMP,
                    descricao: descricaoCompleta || chamado.DESCRICAO || '',
                    descricao_completa: descricaoCompleta !== null,
                    dataprev: chamado.DATAPREV_RETORNO,
                    responsavel: chamado.RESPONSAVEL
                };

                const res = await fetch('salvar_chamado_espelho.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                }).then(r => r.json());

                if (res.sucesso) {
                    window.chamadosLocais[id] = 0;
                    btnSalvar.outerHTML = `<button type="button" class="btn btn-sm btn-success fw-bold shadow-sm btn-action" title="Salvo Localmente"><i class="bi bi-cloud-check"></i> SALVO</button>`;
                } else {
                    alert('Erro ao salvar localmente: ' + res.erro);
                    btnSalvar.disabled = false;
                    btnSalvar.innerHTML = '<i class="bi bi-cloud-arrow-down"></i> SALVAR';
                }
            } catch (err) {
                console.error(err);
                alert('Erro ao salvar localmente.');
                btnSalvar.disabled = false;
                btnSalvar.innerHTML = '<i class="bi bi-cloud-arrow-down"></i> SALVAR';
            }
            return;
        }

        const btnComprovante = event.target.closest('.btn-copy-comprovante-link');
        if (btnComprovante) {
            const id = parseInt(btnComprovante.dataset.id);
            const chamado = todos.find(c => c.ID == id);
            if (!chamado) return;

            const originalHtml = btnComprovante.innerHTML;
            btnComprovante.disabled = true;
            btnComprovante.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';

            try {
                const descricaoCompleta = await obterDescricaoCompletaDoChamado(id);
                const payload = {
                    id: chamado.ID,
                    id_cliente: chamado.ID_CLIENTE,
                    fantasia: chamado.FANTASIA || chamado.RAZAOSOCIAL,
                    status: chamado.CHAMADO_STATUS,
                    tipo: chamado.TIPOACOMP,
                    descricao: descricaoCompleta || chamado.DESCRICAO || '',
                    descricao_completa: descricaoCompleta !== null,
                    dataprev: chamado.DATAPREV_RETORNO,
                    responsavel: chamado.RESPONSAVEL
                };

                const saveRes = await fetch('salvar_chamado_espelho.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                }).then(r => r.json());

                if (!saveRes.sucesso) {
                    throw new Error('Falha ao salvar chamado antes de gerar comprovante.');
                }

                if(!window.chamadosLocais) window.chamadosLocais = {};
                window.chamadosLocais[id] = 0;
                const btnSalvar = document.querySelector(`.btn-salvar-local[data-id="${id}"]`);
                if (btnSalvar) {
                    btnSalvar.outerHTML = `<button type="button" class="btn btn-sm btn-success fw-bold shadow-sm btn-action" title="Salvo Localmente"><i class="bi bi-cloud-check"></i> SALVO</button>`;
                }

                const response = await fetch('gerar_pdf_chamado.php?id=' + encodeURIComponent(id));
                const rawText = await response.text();
                let res = null;

                try {
                    res = rawText ? JSON.parse(rawText) : null;
                } catch (e) {
                    throw new Error(rawText || 'Resposta do servidor inválida.');
                }

                if (!response.ok || !res || res.sucesso === false) {
                    throw new Error(res && res.erro ? res.erro : 'Erro ao gerar comprovante.');
                }

                copiarTextoAreaTransferencia(`Chamado de suporte nº #${id} em aberto, só aguardar.`, 'Mensagem copiada!');
            } catch (err) {
                console.error(err);
                alert(err && err.message ? err.message : 'Erro de rede ao gerar link do comprovante.');
            } finally {
                btnComprovante.disabled = false;
                btnComprovante.innerHTML = originalHtml;
            }
            return;
        }

        const btn = event.target.closest('.copy-whatsapp-message');
        if (!btn) return;
        const msg = btn.dataset.message;
        if (msg) {
            copiarTextoAreaTransferencia(msg, 'Mensagem WhatsApp copiada!');
        }
    });

    carregarDados(false);
})();
</script>

<style>
@keyframes spin{to{transform:rotate(360deg)}}
.spin{animation:spin .7s linear infinite;display:inline-block}
</style>

<?php $js_extra=''; include 'footer.php'; ?>
