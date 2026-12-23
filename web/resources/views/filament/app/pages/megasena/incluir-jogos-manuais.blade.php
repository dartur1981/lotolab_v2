<x-filament-panels::page>
    @php
        $stats = $this->getStatsVolante();
        $qtdSelecionadas = count($dezenasSelecionadas);
        $prontoParaSalvar = $qtdSelecionadas === $qtdDezenasJogo;

        $quadrantesDef = [
            ['id' => 1, 'label' => 'Q1 · 01 – 20', 'count' => $stats['q1']],
            ['id' => 2, 'label' => 'Q2 · 21 – 40', 'count' => $stats['q2']],
            ['id' => 3, 'label' => 'Q3 · 41 – 60', 'count' => $stats['q3']],
        ];
    @endphp

    @if(empty($fechamentosOptions))
        <div style="text-align: center; padding: 3rem; background-color: #0d0f12; border-radius: 0.875rem; border: 1px solid #1e2229;">
            <p style="color: #9ca3af; font-size: 1.05rem; margin: 0;">
                Nenhum fechamento da Mega-Sena encontrado. Crie um fechamento primeiro para incluir jogos manuais.
            </p>
        </div>
    @else
        <div style="display: flex; flex-direction: column; gap: 1.25rem; width: 100%;">

            {{-- BARRA SUPERIOR: SELETOR DE FECHAMENTO + ABAS DE MODO --}}
            <div style="
                display: flex;
                align-items: flex-end;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 1rem;
                background-color: #0d0f12;
                border: 1px solid #1e2229;
                padding: 1rem 1.25rem;
                border-radius: 0.875rem;
            ">
                <div style="flex: 1 1 320px; min-width: 240px;">
                    <label for="fechamento-select" style="display: block; font-size: 0.75rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.4rem;">
                        Fechamento de Destino
                    </label>
                    <select
                        id="fechamento-select"
                        wire:model.live="fechamentoId"
                        style="
                            width: 100%;
                            background-color: #11141a;
                            color: #f1f5f9;
                            border: 1px solid #2a3140;
                            border-radius: 0.5rem;
                            padding: 0.55rem 0.85rem;
                            font-size: 0.9rem;
                            font-weight: 600;
                            outline: none;
                        "
                    >
                        @foreach($fechamentosOptions as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Abas de Modo de Entrada --}}
                <div style="display: inline-flex; background: #11141a; border: 1px solid #232730; border-radius: 0.6rem; padding: 0.25rem; gap: 0.25rem;">
                    <button
                        type="button"
                        wire:click="setModoEntrada('volante')"
                        style="
                            padding: 0.5rem 1rem;
                            border-radius: 0.45rem;
                            font-size: 0.85rem;
                            font-weight: 700;
                            border: none;
                            cursor: pointer;
                            transition: all 0.15s ease;
                            background: {{ $modoEntrada === 'volante' ? '#059669' : 'transparent' }};
                            color: {{ $modoEntrada === 'volante' ? '#ffffff' : '#94a3b8' }};
                        "
                    >
                        🎯 Volante Visual
                    </button>
                    <button
                        type="button"
                        wire:click="setModoEntrada('lote')"
                        style="
                            padding: 0.5rem 1rem;
                            border-radius: 0.45rem;
                            font-size: 0.85rem;
                            font-weight: 700;
                            border: none;
                            cursor: pointer;
                            transition: all 0.15s ease;
                            background: {{ $modoEntrada === 'lote' ? '#059669' : 'transparent' }};
                            color: {{ $modoEntrada === 'lote' ? '#ffffff' : '#94a3b8' }};
                        "
                    >
                        📋 Colar / Lote
                    </button>
                </div>
            </div>

            {{-- LAYOUT PRINCIPAL: ESQUERDA (ENTRADA) + DIREITA (RESUMO E JOGOS MANUAIS) --}}
            <div style="display: flex; gap: 1.5rem; align-items: flex-start; width: 100%; flex-wrap: wrap;">

                {{-- COLUNA DA ESQUERDA --}}
                <div style="flex: 1 1 680px; min-width: 0; display: flex; flex-direction: column; gap: 1.25rem;">

                    @if($modoEntrada === 'volante')
                        {{-- BARRA DE CONTROLES E ESTATÍSTICAS DO VOLANTE --}}
                        <div style="
                            display: flex;
                            align-items: center;
                            justify-content: space-between;
                            background-color: #0d0f12;
                            border: 1px solid #1e2229;
                            padding: 1rem 1.25rem;
                            border-radius: 0.875rem;
                            flex-wrap: wrap;
                            gap: 0.85rem;
                        ">
                            <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                                <label for="qtd-dezenas" style="font-size: 0.82rem; font-weight: 600; color: #cbd5e1;">
                                    Dezenas por jogo:
                                </label>
                                <select
                                    id="qtd-dezenas"
                                    wire:model.live="qtdDezenasJogo"
                                    style="
                                        background-color: #161b22;
                                        color: #34d399;
                                        border: 1px solid #2a3140;
                                        border-radius: 0.45rem;
                                        padding: 0.35rem 0.7rem;
                                        font-size: 0.85rem;
                                        font-weight: 800;
                                    "
                                >
                                    @for($q = 6; $q <= 20; $q++)
                                        <option value="{{ $q }}">{{ $q }} dezenas</option>
                                    @endfor
                                </select>
                            </div>

                            <div style="display: flex; align-items: center; gap: 0.9rem; flex-wrap: wrap; font-size: 0.82rem; color: #d1d5db;">
                                <span style="color: #f87171;">🔥 <strong>{{ $stats['quentes'] }}</strong></span>
                                <span style="color: #fbbf24;">⚡ <strong>{{ $stats['mornos'] }}</strong></span>
                                <span style="color: #60a5fa;">❄️ <strong>{{ $stats['frios'] }}</strong></span>
                                <span style="color: #4b5563;">|</span>
                                <span>P/I: <strong>{{ $stats['pares'] }}P / {{ $stats['impares'] }}I</strong></span>
                                <span>Soma: <strong>{{ $stats['soma'] }}</strong></span>
                                <span style="
                                    font-size: 1rem;
                                    font-weight: 800;
                                    color: {{ $prontoParaSalvar ? '#10b981' : '#f59e0b' }};
                                    background: #161b22;
                                    padding: 0.25rem 0.7rem;
                                    border-radius: 0.5rem;
                                    border: 1px solid {{ $prontoParaSalvar ? '#059669' : '#2a3140' }};
                                ">
                                    {{ $qtdSelecionadas }} / {{ $qtdDezenasJogo }}
                                </span>
                            </div>
                        </div>

                        {{-- LEGENDA --}}
                        <div style="display: flex; align-items: center; justify-content: flex-start; gap: 1.25rem; background-color: #0b0d11; border: 1px solid #1e2229; padding: 0.6rem 1.25rem; border-radius: 0.75rem; flex-wrap: wrap;">
                            <span style="font-size: 0.72rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.05em;">Legenda:</span>
                            <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.78rem; color: #cbd5e1;">
                                <span style="width: 13px; height: 13px; border-radius: 9999px; background: radial-gradient(circle at 35% 35%, #fca5a5, #dc2626 55%, #7f1d1d); display: inline-block;"></span>
                                <span>Quente</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.78rem; color: #cbd5e1;">
                                <span style="width: 13px; height: 13px; border-radius: 9999px; background: radial-gradient(circle at 35% 35%, #fde68a, #d97706 55%, #78350f); display: inline-block;"></span>
                                <span>Morna</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.78rem; color: #cbd5e1;">
                                <span style="width: 13px; height: 13px; border-radius: 9999px; background: radial-gradient(circle at 35% 35%, #93c5fd, #1d4ed8 55%, #1e1b4b); display: inline-block;"></span>
                                <span>Fria</span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.78rem; color: #cbd5e1;">
                                <span style="width: 13px; height: 13px; border-radius: 9999px; background: radial-gradient(circle at 35% 35%, #86efac, #16a34a 55%, #14532d); outline: 2px solid #22c55e; display: inline-block;"></span>
                                <span style="color: #34d399; font-weight: 700;">Selecionada</span>
                            </div>
                            @if(!empty($poolFechamento))
                                <div style="display: flex; align-items: center; gap: 0.4rem; font-size: 0.78rem; color: #cbd5e1;">
                                    <span style="width: 13px; height: 13px; border-radius: 9999px; background: #1e293b; outline: 2px solid #a78bfa; display: inline-block;"></span>
                                    <span style="color: #c4b5fd;">No Pool do Fechamento</span>
                                </div>
                            @endif
                        </div>

                        {{-- OS 3 QUADRANTES DA MEGA-SENA (5 SUB-QUADRANTES 2x2 CADA) --}}
                        <div style="display: flex; flex-direction: column; gap: 1.35rem; width: 100%;">
                            @foreach($quadrantesDef as $quadrante)
                                <div style="
                                    border: 1px solid #232730;
                                    background: #0b0d11;
                                    border-radius: 1rem;
                                    padding: 1.4rem 1rem 1.15rem 1rem;
                                    position: relative;
                                ">
                                    <div style="
                                        position: absolute;
                                        top: -0.65rem;
                                        left: 1.5rem;
                                        background: #0b0d11;
                                        padding: 0 0.6rem;
                                        font-family: ui-monospace, monospace;
                                        font-size: 0.82rem;
                                        color: #94a3b8;
                                        letter-spacing: 0.05em;
                                        display: flex;
                                        align-items: center;
                                        gap: 0.5rem;
                                    ">
                                        <span style="color: #cbd5e1; font-weight: 600;">{{ $quadrante['label'] }}</span>
                                        <span style="color: #34d399; font-weight: 700;">({{ $quadrante['count'] }})</span>
                                    </div>

                                    <div style="
                                        display: grid;
                                        grid-template-columns: repeat(5, minmax(0, 1fr));
                                        gap: 0.8rem;
                                        width: 100%;
                                    ">
                                        @for($col = 1; $col <= 5; $col++)
                                            @php
                                                $qIdx = $quadrante['id'] - 1;
                                                $blocoCol = $col - 1;
                                                $linhaBase = $qIdx * 20;
                                                $colStart = $blocoCol * 2 + 1;

                                                $blocoNums = [
                                                    [$linhaBase + $colStart, $linhaBase + $colStart + 1],
                                                    [$linhaBase + $colStart + 10, $linhaBase + $colStart + 11],
                                                ];
                                            @endphp
                                            <div style="
                                                border: 1px solid #1a1e27;
                                                background: #11141a;
                                                border-radius: 0.85rem;
                                                padding: 0.75rem 0.55rem;
                                                display: flex;
                                                flex-direction: column;
                                                align-items: center;
                                                justify-content: center;
                                                gap: 0.55rem;
                                            ">
                                                @foreach($blocoNums as $par)
                                                    <div style="display: flex; gap: 0.55rem;">
                                                        @foreach($par as $num)
                                                            @php
                                                                $isSel = in_array($num, $dezenasSelecionadas, true);
                                                                $isPool = in_array($num, $poolFechamento, true);
                                                                $temp = $tendencias[$num] ?? 'frio';

                                                                if ($isSel) {
                                                                    $bg = 'radial-gradient(circle at 35% 35%, #86efac, #16a34a 55%, #14532d)';
                                                                    $shadow = '0 0 12px rgba(34, 197, 94, 0.65), inset 2px 2px 4px rgba(255,255,255,0.85), inset -2px -2px 5px rgba(0,0,0,0.5)';
                                                                    $border = '2px solid #22c55e';
                                                                } else {
                                                                    if ($temp === 'quente') {
                                                                        $bg = 'radial-gradient(circle at 35% 35%, #fca5a5, #dc2626 55%, #7f1d1d)';
                                                                        $shadow = '0 3px 6px -1px rgba(220,38,38,0.35), inset 2px 2px 4px rgba(255,255,255,0.8), inset -2px -2px 5px rgba(0,0,0,0.4)';
                                                                    } elseif ($temp === 'morno') {
                                                                        $bg = 'radial-gradient(circle at 35% 35%, #fde68a, #d97706 55%, #78350f)';
                                                                        $shadow = '0 3px 6px -1px rgba(217,119,6,0.35), inset 2px 2px 4px rgba(255,255,255,0.8), inset -2px -2px 5px rgba(0,0,0,0.4)';
                                                                    } else {
                                                                        $bg = 'radial-gradient(circle at 35% 35%, #93c5fd, #1d4ed8 55%, #1e1b4b)';
                                                                        $shadow = '0 3px 6px -1px rgba(29,78,216,0.35), inset 2px 2px 4px rgba(255,255,255,0.8), inset -2px -2px 5px rgba(0,0,0,0.4)';
                                                                    }
                                                                    $border = $isPool ? '2px solid #a78bfa' : 'none';
                                                                }
                                                            @endphp
                                                            <button
                                                                type="button"
                                                                wire:click="toggleNumero({{ $num }})"
                                                                style="
                                                                    width: 38px;
                                                                    height: 38px;
                                                                    border-radius: 9999px;
                                                                    background: {{ $bg }};
                                                                    box-shadow: {{ $shadow }};
                                                                    color: #ffffff;
                                                                    text-shadow: 0 1px 2px rgba(0,0,0,0.7);
                                                                    border: {{ $border }};
                                                                    font-weight: 800;
                                                                    font-size: 0.82rem;
                                                                    display: flex;
                                                                    align-items: center;
                                                                    justify-content: center;
                                                                    cursor: pointer;
                                                                    user-select: none;
                                                                    transition: transform 0.12s ease-in-out, filter 0.12s ease-in-out;
                                                                "
                                                                onmouseover="this.style.transform='scale(1.12)'; this.style.filter='brightness(1.08)';"
                                                                onmouseout="this.style.transform='scale(1)'; this.style.filter='brightness(1)';"
                                                                title="Dezena {{ str_pad((string) $num, 2, '0', STR_PAD_LEFT) }}{{ $isPool ? ' (No Pool)' : '' }}"
                                                            >
                                                                {{ str_pad((string) $num, 2, '0', STR_PAD_LEFT) }}
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        {{-- BARRA DE PRÉVIA E AÇÕES DO VOLANTE --}}
                        <div style="
                            background-color: #0d0f12;
                            border: 1px solid #1e2229;
                            border-radius: 0.875rem;
                            padding: 1rem 1.25rem;
                            display: flex;
                            flex-direction: column;
                            gap: 1rem;
                        ">
                            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
                                <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
                                    <span style="font-size: 0.78rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; margin-right: 0.25rem;">
                                        Jogo Atual:
                                    </span>
                                    @if(empty($dezenasSelecionadas))
                                        <span style="font-size: 0.82rem; color: #64748b; font-style: italic;">
                                            Clique nas dezenas acima para montar o jogo...
                                        </span>
                                    @else
                                        @foreach($dezenasSelecionadas as $d)
                                            <span style="
                                                width: 30px;
                                                height: 30px;
                                                border-radius: 9999px;
                                                background: radial-gradient(circle at 35% 35%, #86efac, #16a34a 55%, #14532d);
                                                border: 1px solid #22c55e;
                                                color: #ffffff;
                                                font-size: 0.78rem;
                                                font-weight: 800;
                                                display: inline-flex;
                                                align-items: center;
                                                justify-content: center;
                                            ">
                                                {{ str_pad((string) $d, 2, '0', STR_PAD_LEFT) }}
                                            </span>
                                        @endforeach
                                    @endif
                                </div>
                            </div>

                            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.65rem; border-top: 1px solid #1e2229; padding-top: 0.9rem;">
                                <div style="display: flex; align-items: center; gap: 0.55rem; flex-wrap: wrap;">
                                    <button
                                        type="button"
                                        wire:click="gerarSurpresinha(false)"
                                        style="
                                            padding: 0.5rem 0.9rem;
                                            border-radius: 0.5rem;
                                            font-size: 0.82rem;
                                            font-weight: 700;
                                            background: #1e293b;
                                            color: #e2e8f0;
                                            border: 1px solid #334155;
                                            cursor: pointer;
                                        "
                                    >
                                        🎲 Surpresinha
                                    </button>

                                    @if(count($poolFechamento) >= $qtdDezenasJogo)
                                        <button
                                            type="button"
                                            wire:click="gerarSurpresinha(true)"
                                            style="
                                                padding: 0.5rem 0.9rem;
                                                border-radius: 0.5rem;
                                                font-size: 0.82rem;
                                                font-weight: 700;
                                                background: #2e1065;
                                                color: #ddd6fe;
                                                border: 1px solid #6d28d9;
                                                cursor: pointer;
                                            "
                                        >
                                            ✨ Surpresinha (Pool)
                                        </button>
                                    @endif

                                    <button
                                        type="button"
                                        wire:click="limparVolante"
                                        style="
                                            padding: 0.5rem 0.9rem;
                                            border-radius: 0.5rem;
                                            font-size: 0.82rem;
                                            font-weight: 700;
                                            background: transparent;
                                            color: #94a3b8;
                                            border: 1px solid #334155;
                                            cursor: pointer;
                                        "
                                    >
                                        Limpar
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    wire:click="adicionarJogoVolante"
                                    @if(!$prontoParaSalvar) disabled @endif
                                    style="
                                        padding: 0.6rem 1.35rem;
                                        border-radius: 0.55rem;
                                        font-size: 0.88rem;
                                        font-weight: 800;
                                        border: none;
                                        cursor: {{ $prontoParaSalvar ? 'pointer' : 'not-allowed' }};
                                        background: {{ $prontoParaSalvar ? '#059669' : '#1f2937' }};
                                        color: {{ $prontoParaSalvar ? '#ffffff' : '#6b7280' }};
                                        box-shadow: {{ $prontoParaSalvar ? '0 0 12px rgba(16, 185, 129, 0.35)' : 'none' }};
                                    "
                                >
                                    ➕ Adicionar Jogo ao Fechamento
                                </button>
                            </div>
                        </div>

                    @else
                        {{-- MODO LOTE: COLAR / DIGITAR VÁRIOS JOGOS --}}
                        <div style="
                            background-color: #0d0f12;
                            border: 1px solid #1e2229;
                            border-radius: 0.875rem;
                            padding: 1.25rem;
                            display: flex;
                            flex-direction: column;
                            gap: 1rem;
                        ">
                            <div>
                                <h3 style="font-size: 0.95rem; font-weight: 700; color: #f1f5f9; margin: 0 0 0.35rem 0;">
                                    Importar Jogos em Lote (um jogo por linha)
                                </h3>
                                <p style="font-size: 0.8rem; color: #94a3b8; margin: 0; line-height: 1.5;">
                                    Digite ou cole as dezenas separadas por espaço, vírgula, hífen ou ponto-e-vírgula (de 6 a 20 dezenas entre 01 e 60 por linha). Jogos duplicados são ignorados automaticamente.
                                </p>
                                <div style="margin-top: 0.6rem; padding: 0.6rem 0.85rem; background: #11141a; border: 1px solid #1e2433; border-radius: 0.5rem; font-family: ui-monospace, monospace; font-size: 0.78rem; color: #94a3b8;">
                                    05 12 23 34 45 58<br>
                                    01, 09, 17, 28, 39, 52<br>
                                    03-14-21-33-44-60
                                </div>
                            </div>

                            <textarea
                                wire:model="textoLote"
                                rows="12"
                                placeholder="Cole seus jogos aqui, um por linha..."
                                style="
                                    width: 100%;
                                    background-color: #090b0f;
                                    color: #f1f5f9;
                                    border: 1px solid #2a3140;
                                    border-radius: 0.6rem;
                                    padding: 0.85rem 1rem;
                                    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                                    font-size: 0.88rem;
                                    line-height: 1.6;
                                    resize: vertical;
                                "
                            ></textarea>

                            @if(!empty($errosLote))
                                <div style="
                                    background: rgba(127, 29, 29, 0.25);
                                    border: 1px solid #b91c1c;
                                    border-radius: 0.6rem;
                                    padding: 0.85rem 1rem;
                                    color: #fca5a5;
                                    font-size: 0.8rem;
                                ">
                                    <div style="font-weight: 700; margin-bottom: 0.4rem;">⚠️ Linhas com erro (não importadas):</div>
                                    <ul style="margin: 0; padding-left: 1.2rem; display: flex; flex-direction: column; gap: 0.25rem;">
                                        @foreach($errosLote as $erro)
                                            <li>{{ $erro }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
                                <button
                                    type="button"
                                    wire:click="$set('textoLote', ''); $set('errosLote', [])"
                                    style="
                                        padding: 0.5rem 0.95rem;
                                        border-radius: 0.5rem;
                                        font-size: 0.82rem;
                                        font-weight: 700;
                                        background: transparent;
                                        color: #94a3b8;
                                        border: 1px solid #334155;
                                        cursor: pointer;
                                    "
                                >
                                    Limpar Texto
                                </button>

                                <button
                                    type="button"
                                    wire:click="importarJogosLote"
                                    style="
                                        padding: 0.6rem 1.35rem;
                                        border-radius: 0.55rem;
                                        font-size: 0.88rem;
                                        font-weight: 800;
                                        border: none;
                                        cursor: pointer;
                                        background: #059669;
                                        color: #ffffff;
                                        box-shadow: 0 0 12px rgba(16, 185, 129, 0.35);
                                    "
                                >
                                    📥 Importar Jogos no Fechamento
                                </button>
                            </div>
                        </div>
                    @endif

                </div>

                {{-- COLUNA DA DIREITA: RESUMO + JOGOS DO FECHAMENTO (MANUAIS E GERADOS) --}}
                <div style="flex: 0 0 400px; max-width: 100%; min-width: 320px; display: flex; flex-direction: column; gap: 1.25rem;">

                    {{-- CARD 1: RESUMO DO FECHAMENTO --}}
                    <div style="background-color: #0d0f12; border: 1px solid #1e2229; border-radius: 0.875rem; padding: 1.25rem;">
                        <div style="font-size: 0.8rem; font-weight: 700; color: #cbd5e1; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.85rem;">
                            📊 Resumo do Fechamento
                        </div>

                        <div style="font-size: 0.92rem; font-weight: 700; color: #ffffff; margin-bottom: 0.85rem;">
                            {{ $fechamentoTitulo ?? 'Selecione um fechamento' }}
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.55rem; margin-bottom: 1rem;">
                            <div style="background: #11141a; border: 1px solid #1e2433; border-radius: 0.6rem; padding: 0.6rem 0.65rem;">
                                <div style="font-size: 0.66rem; color: #94a3b8; text-transform: uppercase;">Total</div>
                                <div style="font-size: 1.2rem; font-weight: 800; color: #f8fafc;">{{ $totalJogosFechamento }}</div>
                            </div>
                            <div style="background: #11141a; border: 1px solid rgba(167, 139, 250, 0.35); border-radius: 0.6rem; padding: 0.6rem 0.65rem;">
                                <div style="font-size: 0.66rem; color: #c4b5fd; text-transform: uppercase;">Manuais</div>
                                <div style="font-size: 1.2rem; font-weight: 800; color: #ddd6fe;">{{ $totalJogosManuais }}</div>
                            </div>
                            <div style="background: #11141a; border: 1px solid rgba(96, 165, 250, 0.35); border-radius: 0.6rem; padding: 0.6rem 0.65rem;">
                                <div style="font-size: 0.66rem; color: #93c5fd; text-transform: uppercase;">Gerados</div>
                                <div style="font-size: 1.2rem; font-weight: 800; color: #bfdbfe;">{{ $totalJogosGerados }}</div>
                            </div>
                        </div>

                        @if($totalJogosManuais > 0 || $totalJogosGerados > 0)
                            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: {{ !empty($poolFechamento) ? '1rem' : '0' }};">
                                @if($totalJogosManuais > 0)
                                    <button
                                        type="button"
                                        wire:click="excluirPorOrigem('manual')"
                                        wire:confirm="Tem certeza que deseja excluir TODOS os {{ $totalJogosManuais }} jogo(s) manual(is) deste fechamento?"
                                        style="
                                            flex: 1 1 140px;
                                            padding: 0.45rem 0.65rem;
                                            border-radius: 0.5rem;
                                            font-size: 0.74rem;
                                            font-weight: 700;
                                            background: rgba(127, 29, 29, 0.35);
                                            color: #fca5a5;
                                            border: 1px solid rgba(239, 68, 68, 0.45);
                                            cursor: pointer;
                                        "
                                    >
                                        🗑️ Excluir Manuais ({{ $totalJogosManuais }})
                                    </button>
                                @endif
                                @if($totalJogosGerados > 0)
                                    <button
                                        type="button"
                                        wire:click="excluirPorOrigem('gerado')"
                                        wire:confirm="Tem certeza que deseja excluir TODOS os {{ $totalJogosGerados }} jogo(s) gerado(s) deste fechamento?"
                                        style="
                                            flex: 1 1 140px;
                                            padding: 0.45rem 0.65rem;
                                            border-radius: 0.5rem;
                                            font-size: 0.74rem;
                                            font-weight: 700;
                                            background: rgba(127, 29, 29, 0.35);
                                            color: #fca5a5;
                                            border: 1px solid rgba(239, 68, 68, 0.45);
                                            cursor: pointer;
                                        "
                                    >
                                        🗑️ Excluir Gerados ({{ $totalJogosGerados }})
                                    </button>
                                @endif
                            </div>
                        @endif

                        @if(!empty($poolFechamento))
                            <div style="border-top: 1px solid #1e2229; padding-top: 0.85rem;">
                                <div style="font-size: 0.72rem; font-weight: 700; color: #c4b5fd; text-transform: uppercase; margin-bottom: 0.5rem;">
                                    Pool do Fechamento ({{ count($poolFechamento) }} dezenas)
                                </div>
                                <div style="display: flex; flex-wrap: wrap; gap: 0.3rem;">
                                    @foreach(collect($poolFechamento)->sort()->values() as $n)
                                        <span style="
                                            width: 24px;
                                            height: 24px;
                                            border-radius: 9999px;
                                            background: #1e1b4b;
                                            border: 1px solid #7c3aed;
                                            color: #ddd6fe;
                                            font-size: 0.68rem;
                                            font-weight: 700;
                                            display: inline-flex;
                                            align-items: center;
                                            justify-content: center;
                                        ">
                                            {{ str_pad((string) $n, 2, '0', STR_PAD_LEFT) }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- CARD 2: JOGOS DO FECHAMENTO (MANUAIS E GERADOS) --}}
                    @php
                        $jogosExibidos = $this->getJogosFiltrados();
                    @endphp
                    <div style="background-color: #0d0f12; border: 1px solid #1e2229; border-radius: 0.875rem; padding: 1.25rem;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem; gap: 0.5rem; flex-wrap: wrap;">
                            <span style="font-size: 0.8rem; font-weight: 700; color: #cbd5e1; text-transform: uppercase; letter-spacing: 0.05em;">
                                🎟️ Jogos do Fechamento ({{ count($jogosExibidos) }})
                            </span>
                        </div>

                        {{-- Filtro de Origem --}}
                        <div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.25rem; background: #11141a; border: 1px solid #1e2433; border-radius: 0.5rem; padding: 0.2rem; margin-bottom: 0.85rem;">
                            <button
                                type="button"
                                wire:click="setFiltroOrigem('todos')"
                                style="
                                    padding: 0.35rem 0.4rem;
                                    border-radius: 0.38rem;
                                    font-size: 0.74rem;
                                    font-weight: 700;
                                    border: none;
                                    cursor: pointer;
                                    background: {{ $filtroOrigem === 'todos' ? '#334155' : 'transparent' }};
                                    color: {{ $filtroOrigem === 'todos' ? '#ffffff' : '#94a3b8' }};
                                "
                            >
                                Todos ({{ $totalJogosFechamento }})
                            </button>
                            <button
                                type="button"
                                wire:click="setFiltroOrigem('manual')"
                                style="
                                    padding: 0.35rem 0.4rem;
                                    border-radius: 0.38rem;
                                    font-size: 0.74rem;
                                    font-weight: 700;
                                    border: none;
                                    cursor: pointer;
                                    background: {{ $filtroOrigem === 'manual' ? '#4c1d95' : 'transparent' }};
                                    color: {{ $filtroOrigem === 'manual' ? '#ddd6fe' : '#94a3b8' }};
                                "
                            >
                                Manuais ({{ $totalJogosManuais }})
                            </button>
                            <button
                                type="button"
                                wire:click="setFiltroOrigem('gerado')"
                                style="
                                    padding: 0.35rem 0.4rem;
                                    border-radius: 0.38rem;
                                    font-size: 0.74rem;
                                    font-weight: 700;
                                    border: none;
                                    cursor: pointer;
                                    background: {{ $filtroOrigem === 'gerado' ? '#1e3a5f' : 'transparent' }};
                                    color: {{ $filtroOrigem === 'gerado' ? '#93c5fd' : '#94a3b8' }};
                                "
                            >
                                Gerados ({{ $totalJogosGerados }})
                            </button>
                        </div>

                        @if(empty($jogosExibidos))
                            <div style="text-align: center; padding: 1.25rem 0.5rem; color: #64748b; font-size: 0.82rem; font-style: italic;">
                                Nenhum jogo encontrado para este filtro.
                            </div>
                        @else
                            <div style="display: flex; flex-direction: column; gap: 0.65rem; max-height: 480px; overflow-y: auto; padding-right: 0.2rem;">
                                @foreach($jogosExibidos as $jm)
                                    @php
                                        $statusLabel = match ($jm['status']) {
                                            '4' => 'Apostado',
                                            '3' => 'Lançado',
                                            '1' => 'Divergente',
                                            default => 'Pendente',
                                        };
                                        $statusColor = match ($jm['status']) {
                                            '4' => '#34d399',
                                            '3' => '#38bdf8',
                                            '1' => '#fbbf24',
                                            default => '#9ca3af',
                                        };
                                        $tipoLabel = $jm['is_manual'] ? 'manual' : 'gerado';
                                    @endphp
                                    <div style="
                                        background: #11141a;
                                        border: 1px solid {{ $jm['is_manual'] ? 'rgba(167, 139, 250, 0.28)' : '#1e2433' }};
                                        border-radius: 0.65rem;
                                        padding: 0.65rem 0.75rem;
                                        display: flex;
                                        flex-direction: column;
                                        gap: 0.5rem;
                                    ">
                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.4rem; flex-wrap: wrap;">
                                            <div style="display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap;">
                                                <span style="font-size: 0.72rem; font-weight: 800; color: #cbd5e1;">
                                                    #{{ $jm['id'] }}
                                                </span>
                                                @if($jm['is_manual'])
                                                    <span style="font-size: 0.66rem; font-weight: 700; padding: 0.1rem 0.45rem; border-radius: 0.3rem; background: #4c1d95; color: #ddd6fe; border: 1px solid rgba(167, 139, 250, 0.45);">
                                                        ✍️ Manual
                                                    </span>
                                                @else
                                                    <span style="font-size: 0.66rem; font-weight: 700; padding: 0.1rem 0.45rem; border-radius: 0.3rem; background: #1e3a5f; color: #93c5fd; border: 1px solid rgba(96, 165, 250, 0.4);">
                                                        ⚙️ Gerado
                                                    </span>
                                                @endif
                                                <span style="font-size: 0.68rem; font-weight: 700; color: {{ $statusColor }};">
                                                    · {{ $statusLabel }}
                                                </span>
                                                @if(!empty($resultadoFechamento))
                                                    <span style="font-size: 0.68rem; font-weight: 700; color: #34d399;">
                                                        · {{ $jm['acertos'] }} acerto(s)
                                                    </span>
                                                @endif
                                            </div>
                                            <button
                                                type="button"
                                                wire:click="removerJogo({{ $jm['id'] }})"
                                                wire:confirm="Excluir este jogo {{ $tipoLabel }} (#{{ $jm['id'] }}) do fechamento?"
                                                style="
                                                    background: transparent;
                                                    border: none;
                                                    color: #f87171;
                                                    font-size: 0.72rem;
                                                    font-weight: 700;
                                                    cursor: pointer;
                                                    padding: 0.1rem 0.35rem;
                                                "
                                                title="Excluir jogo {{ $tipoLabel }}"
                                            >
                                                ✕ Excluir
                                            </button>
                                        </div>

                                        <div style="display: flex; flex-wrap: wrap; gap: 0.3rem;">
                                            @foreach($jm['dezenas'] as $dz)
                                                @php
                                                    $acertou = !empty($resultadoFechamento) && in_array($dz, $resultadoFechamento, true);
                                                @endphp
                                                <span style="
                                                    width: 26px;
                                                    height: 26px;
                                                    border-radius: 9999px;
                                                    background: {{ $acertou ? '#16a34a' : '#334155' }};
                                                    border: 1px solid {{ $acertou ? '#22c55e' : '#475569' }};
                                                    color: #ffffff;
                                                    font-size: 0.7rem;
                                                    font-weight: 700;
                                                    display: inline-flex;
                                                    align-items: center;
                                                    justify-content: center;
                                                ">
                                                    {{ str_pad((string) $dz, 2, '0', STR_PAD_LEFT) }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                </div>

            </div>
        </div>
    @endif
</x-filament-panels::page>
