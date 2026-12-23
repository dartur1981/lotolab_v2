<?php

namespace App\Filament\App\Pages\Megasena;

use App\Filament\App\Resources\Megasena\MegasenaFechamentos\MegasenaFechamentoResource;
use App\Filament\Concerns\BelongsToMegasena;
use App\Models\Megasena\MegasenaFechamento;
use App\Models\Megasena\MegasenaFechamentoJogo;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

class IncluirJogosManuais extends Page
{
    use BelongsToMegasena;

    protected static ?string $slug = 'megasena/incluir-jogos-manuais';
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-plus-circle';
    protected static string|\UnitEnum|null $navigationGroup = 'Mega-Sena';
    protected static ?string $navigationLabel = 'Jogos Manuais';
    protected static ?string $title = 'Incluir Jogos Manuais – Mega-Sena';
    protected static ?int $navigationSort = 35;

    protected string $view = 'filament.app.pages.megasena.incluir-jogos-manuais';

    #[Url(as: 'fechamento_id')]
    public ?int $fechamentoId = null;

    public string $modoEntrada = 'volante';
    public string $filtroOrigem = 'todos';
    public int $qtdDezenasJogo = 6;
    public array $dezenasSelecionadas = [];
    public string $textoLote = '';
    public array $errosLote = [];

    public array $tendencias = [];
    public array $fechamentosOptions = [];
    public array $jogosFechamento = [];
    public array $poolFechamento = [];
    public array $resultadoFechamento = [];
    public ?string $fechamentoTitulo = null;
    public int $totalJogosFechamento = 0;
    public int $totalJogosManuais = 0;
    public int $totalJogosGerados = 0;

    public function getMaxContentWidth(): \Filament\Support\Enums\Width|string|null
    {
        return \Filament\Support\Enums\Width::Full;
    }

    public function mount(): void
    {
        $this->loadTendencias();
        $this->loadFechamentosOptions();

        if ($this->fechamentoId && !array_key_exists($this->fechamentoId, $this->fechamentosOptions)) {
            $this->fechamentoId = null;
        }

        if (!$this->fechamentoId && !empty($this->fechamentosOptions)) {
            $this->fechamentoId = (int) array_key_first($this->fechamentosOptions);
        }

        $this->carregarFechamentoAtivo();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('voltar_fechamento')
                ->label('Ver Fechamento')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->visible(fn () => (bool) $this->fechamentoId)
                ->url(fn () => MegasenaFechamentoResource::getUrl('view', ['record' => $this->fechamentoId])),
        ];
    }

    public function updatedFechamentoId($value): void
    {
        $this->fechamentoId = $value ? (int) $value : null;
        $this->dezenasSelecionadas = [];
        $this->errosLote = [];
        $this->carregarFechamentoAtivo();
    }

    public function updatedQtdDezenasJogo($value): void
    {
        $qtd = max(6, min(20, (int) $value));
        $this->qtdDezenasJogo = $qtd;

        if (count($this->dezenasSelecionadas) > $qtd) {
            $this->dezenasSelecionadas = array_slice($this->dezenasSelecionadas, 0, $qtd);
        }
    }

    public function setModoEntrada(string $modo): void
    {
        if (in_array($modo, ['volante', 'lote'], true)) {
            $this->modoEntrada = $modo;
            $this->errosLote = [];
        }
    }

    public function setFiltroOrigem(string $filtro): void
    {
        if (in_array($filtro, ['todos', 'manual', 'gerado'], true)) {
            $this->filtroOrigem = $filtro;
        }
    }

    public function getJogosFiltrados(): array
    {
        if ($this->filtroOrigem === 'manual') {
            return array_values(array_filter($this->jogosFechamento, fn ($j) => $j['is_manual']));
        }
        if ($this->filtroOrigem === 'gerado') {
            return array_values(array_filter($this->jogosFechamento, fn ($j) => !$j['is_manual']));
        }

        return $this->jogosFechamento;
    }

    public function loadFechamentosOptions(): void
    {
        $fechamentos = MegasenaFechamento::with('bolao')
            ->withCount('jogos')
            ->orderByDesc('id')
            ->get();

        $options = [];
        foreach ($fechamentos as $f) {
            $nomeBolao = $f->bolao?->nome ?? "Fechamento #{$f->id}";
            $options[$f->id] = "#{$f->id} – {$nomeBolao} ({$f->jogos_count} jogos)";
        }

        $this->fechamentosOptions = $options;
    }

    public function carregarFechamentoAtivo(): void
    {
        $this->fechamentoTitulo = null;
        $this->totalJogosFechamento = 0;
        $this->totalJogosManuais = 0;
        $this->totalJogosGerados = 0;
        $this->poolFechamento = [];
        $this->resultadoFechamento = [];
        $this->jogosFechamento = [];

        if (!$this->fechamentoId) {
            return;
        }

        $fechamento = MegasenaFechamento::with('bolao')->find($this->fechamentoId);
        if (!$fechamento) {
            $this->fechamentoId = null;
            return;
        }

        $this->fechamentoTitulo = $fechamento->bolao
            ? "Fechamento Mega-Sena – {$fechamento->bolao->nome}"
            : "Fechamento Mega-Sena #{$fechamento->id}";

        $this->poolFechamento = $this->parseIntArray($fechamento->dezenas);
        $this->resultadoFechamento = $this->parseIntArray($fechamento->resultado);

        $todosJogos = $fechamento->jogos()
            ->orderByDesc('id')
            ->get();

        $this->totalJogosFechamento = $todosJogos->count();

        $manuais = 0;
        $gerados = 0;

        $this->jogosFechamento = $todosJogos->map(function (MegasenaFechamentoJogo $jogo) use (&$manuais, &$gerados) {
            $dezenas = $this->parseIntArray($jogo->dezenas);
            sort($dezenas);
            $isManual = $jogo->isManual();

            if ($isManual) {
                $manuais++;
            } else {
                $gerados++;
            }

            return [
                'id' => $jogo->id,
                'dezenas' => $dezenas,
                'is_manual' => $isManual,
                'origem' => $isManual ? 'Manual' : 'Gerado',
                'grupos' => $jogo->grupos ?: null,
                'status' => (string) ($jogo->status ?? '0'),
                'acertos' => (int) ($jogo->acertos ?? 0),
                'created_at' => $jogo->created_at?->format('d/m H:i') ?? '',
            ];
        })->toArray();

        $this->totalJogosManuais = $manuais;
        $this->totalJogosGerados = $gerados;
    }

    public function loadTendencias(): void
    {
        try {
            $records = DB::connection('analytics_megasena')->select('SELECT dezena, temperatura FROM tendencias_dezenas_megasena');
        } catch (\Throwable $e) {
            try {
                $dbName = config('database.connections.analytics_megasena.database', 'lotolab_megasena_analytics_v2');
                $records = DB::select("SELECT dezena, temperatura FROM {$dbName}.tendencias_dezenas_megasena");
            } catch (\Throwable $e2) {
                $records = [];
            }
        }

        $this->tendencias = [];
        foreach ($records as $r) {
            $tempRaw = strtolower(trim($r->temperatura ?? ''));
            $this->tendencias[(int) $r->dezena] = match ($tempRaw) {
                'quente' => 'quente',
                'morna', 'morno' => 'morno',
                default => 'frio',
            };
        }
    }

    public function toggleNumero(int $numero): void
    {
        if ($numero < 1 || $numero > 60) {
            return;
        }

        if (in_array($numero, $this->dezenasSelecionadas, true)) {
            $this->dezenasSelecionadas = array_values(array_diff($this->dezenasSelecionadas, [$numero]));
            return;
        }

        if (count($this->dezenasSelecionadas) >= $this->qtdDezenasJogo) {
            Notification::make()
                ->title("Limite de {$this->qtdDezenasJogo} dezenas atingido.")
                ->body('Desmarque alguma dezena ou aumente a quantidade de dezenas por jogo.')
                ->warning()
                ->send();
            return;
        }

        $this->dezenasSelecionadas[] = $numero;
        sort($this->dezenasSelecionadas);
    }

    public function limparVolante(): void
    {
        $this->dezenasSelecionadas = [];
    }

    public function gerarSurpresinha(bool $apenasPool = false): void
    {
        $universo = ($apenasPool && count($this->poolFechamento) >= $this->qtdDezenasJogo)
            ? $this->poolFechamento
            : range(1, 60);

        shuffle($universo);
        $selecionadas = array_slice($universo, 0, $this->qtdDezenasJogo);
        sort($selecionadas);

        $this->dezenasSelecionadas = array_map('intval', $selecionadas);
    }

    public function adicionarJogoVolante(): void
    {
        if (!$this->fechamentoId) {
            Notification::make()
                ->title('Selecione um fechamento primeiro.')
                ->warning()
                ->send();
            return;
        }

        $dezenas = array_values(array_unique(array_map('intval', $this->dezenasSelecionadas)));
        sort($dezenas);

        if (count($dezenas) !== $this->qtdDezenasJogo) {
            Notification::make()
                ->title("Selecione exatamente {$this->qtdDezenasJogo} dezenas.")
                ->body('Atualmente há ' . count($dezenas) . ' dezena(s) selecionada(s).')
                ->warning()
                ->send();
            return;
        }

        $fechamento = MegasenaFechamento::find($this->fechamentoId);
        if (!$fechamento) {
            Notification::make()->title('Fechamento não encontrado.')->danger()->send();
            return;
        }

        $assinatura = implode('-', $dezenas);
        $existentes = $this->getAssinaturasExistentes($fechamento);

        if (isset($existentes[$assinatura])) {
            Notification::make()
                ->title('Jogo duplicado!')
                ->body('Esta combinação já existe neste fechamento.')
                ->warning()
                ->send();
            return;
        }

        $acertos = $this->calcularAcertos($dezenas, $this->resultadoFechamento);

        MegasenaFechamentoJogo::create([
            'fechamento_id' => $fechamento->id,
            'dezenas' => $dezenas,
            'grupos' => 'Manual',
            'status' => 0,
            'acertos' => $acertos,
        ]);

        $fechamento->update([
            'quantidade_jogos' => $fechamento->jogos()->count(),
        ]);

        $this->dezenasSelecionadas = [];
        $this->loadFechamentosOptions();
        $this->carregarFechamentoAtivo();

        Notification::make()
            ->title('Jogo manual incluído!')
            ->body('Dezenas: ' . implode(' - ', array_map(fn ($n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT), $dezenas)))
            ->success()
            ->send();
    }

    public function importarJogosLote(): void
    {
        $this->errosLote = [];

        if (!$this->fechamentoId) {
            Notification::make()->title('Selecione um fechamento primeiro.')->warning()->send();
            return;
        }

        $texto = trim($this->textoLote);
        if ($texto === '') {
            Notification::make()->title('Informe ao menos um jogo no campo de texto.')->warning()->send();
            return;
        }

        $fechamento = MegasenaFechamento::find($this->fechamentoId);
        if (!$fechamento) {
            Notification::make()->title('Fechamento não encontrado.')->danger()->send();
            return;
        }

        $linhas = preg_split('/\r\n|\r|\n/', $texto);
        $existentes = $this->getAssinaturasExistentes($fechamento);

        $validos = [];
        $duplicados = 0;
        $linhasComErro = [];

        foreach ($linhas as $idx => $linhaOriginal) {
            $linha = trim($linhaOriginal);
            if ($linha === '') {
                continue;
            }

            $numLinha = $idx + 1;
            $parsed = $this->parseLinhaJogo($linha);

            if (!$parsed['ok']) {
                $this->errosLote[] = "Linha {$numLinha}: {$parsed['erro']} ({$linha})";
                $linhasComErro[] = $linhaOriginal;
                continue;
            }

            $dezenas = $parsed['dezenas'];
            $assinatura = implode('-', $dezenas);

            if (isset($existentes[$assinatura])) {
                $duplicados++;
                continue;
            }

            $existentes[$assinatura] = true;
            $validos[] = $dezenas;
        }

        if (empty($validos)) {
            if ($duplicados > 0 && empty($this->errosLote)) {
                Notification::make()
                    ->title('Nenhum jogo novo importado.')
                    ->body("{$duplicados} jogo(s) ignorado(s) por já existirem no fechamento.")
                    ->warning()
                    ->send();
            } else {
                Notification::make()
                    ->title('Nenhum jogo válido encontrado.')
                    ->body('Verifique os erros listados abaixo.')
                    ->danger()
                    ->send();
            }
            return;
        }

        $resultado = $this->parseIntArray($fechamento->resultado);

        DB::transaction(function () use ($fechamento, $validos, $resultado) {
            foreach ($validos as $dezenas) {
                MegasenaFechamentoJogo::create([
                    'fechamento_id' => $fechamento->id,
                    'dezenas' => $dezenas,
                    'grupos' => 'Manual',
                    'status' => 0,
                    'acertos' => $this->calcularAcertos($dezenas, $resultado),
                ]);
            }

            $fechamento->update([
                'quantidade_jogos' => $fechamento->jogos()->count(),
            ]);
        });

        // Mantém no textarea apenas as linhas com erro para facilitar correção
        $this->textoLote = implode("\n", $linhasComErro);

        $this->loadFechamentosOptions();
        $this->carregarFechamentoAtivo();

        $resumo = count($validos) . ' jogo(s) manual(is) importado(s) com sucesso.';
        if ($duplicados > 0) {
            $resumo .= " {$duplicados} duplicado(s) ignorado(s).";
        }
        if (!empty($this->errosLote)) {
            $resumo .= ' ' . count($this->errosLote) . ' linha(s) com erro mantida(s) para correção.';
        }

        Notification::make()
            ->title('Importação concluída!')
            ->body($resumo)
            ->success()
            ->send();
    }

    public function removerJogo(int $jogoId): void
    {
        if (!$this->fechamentoId) {
            return;
        }

        $jogo = MegasenaFechamentoJogo::where('id', $jogoId)
            ->where('fechamento_id', $this->fechamentoId)
            ->first();

        if (!$jogo) {
            Notification::make()->title('Jogo não encontrado neste fechamento.')->warning()->send();
            return;
        }

        $tipo = $jogo->isManual() ? 'manual' : 'gerado';
        $jogo->delete();

        $this->loadFechamentosOptions();
        $this->carregarFechamentoAtivo();

        Notification::make()
            ->title("Jogo {$tipo} #{$jogoId} excluído.")
            ->success()
            ->send();
    }

    public function excluirPorOrigem(string $origem): void
    {
        if (!$this->fechamentoId || !in_array($origem, ['manual', 'gerado'], true)) {
            return;
        }

        $fechamento = MegasenaFechamento::find($this->fechamentoId);
        if (!$fechamento) {
            return;
        }

        $query = $fechamento->jogos();
        if ($origem === 'manual') {
            $query->whereRaw("LOWER(TRIM(COALESCE(grupos, ''))) = 'manual'");
        } else {
            $query->whereRaw("LOWER(TRIM(COALESCE(grupos, ''))) != 'manual'");
        }

        $removidos = $query->delete();

        $fechamento->update([
            'quantidade_jogos' => $fechamento->jogos()->count(),
        ]);

        $this->loadFechamentosOptions();
        $this->carregarFechamentoAtivo();

        $label = $origem === 'manual' ? 'manual(is)' : 'gerado(s)';
        if ($removidos === 0) {
            Notification::make()
                ->title("Nenhum jogo {$label} para excluir.")
                ->info()
                ->send();
            return;
        }

        Notification::make()
            ->title("{$removidos} jogo(s) {$label} excluído(s)!")
            ->success()
            ->send();
    }

    public function getStatsVolante(): array
    {
        $q1 = $q2 = $q3 = $pares = $soma = $quentes = $mornos = $frios = 0;

        foreach ($this->dezenasSelecionadas as $d) {
            $soma += $d;
            if ($d % 2 === 0) {
                $pares++;
            }
            if ($d <= 20) {
                $q1++;
            } elseif ($d <= 40) {
                $q2++;
            } else {
                $q3++;
            }

            $t = $this->tendencias[$d] ?? 'frio';
            if ($t === 'quente') {
                $quentes++;
            } elseif ($t === 'morno') {
                $mornos++;
            } else {
                $frios++;
            }
        }

        return [
            'q1' => $q1,
            'q2' => $q2,
            'q3' => $q3,
            'pares' => $pares,
            'impares' => count($this->dezenasSelecionadas) - $pares,
            'soma' => $soma,
            'quentes' => $quentes,
            'mornos' => $mornos,
            'frios' => $frios,
        ];
    }

    protected function parseLinhaJogo(string $linha): array
    {
        // Remove prefixos comuns como "J01:", "Jogo 1 -", "Aposta 02:"
        $limpa = preg_replace('/^(?:j|jogo|aposta)\s*\d+\s*[:\-–]\s*/i', '', trim($linha));

        preg_match_all('/\d+/', (string) $limpa, $matches);
        $numsRaw = $matches[0] ?? [];

        if (empty($numsRaw)) {
            return ['ok' => false, 'erro' => 'nenhuma dezena encontrada'];
        }

        $dezenas = [];
        foreach ($numsRaw as $raw) {
            $n = (int) $raw;
            if ($n < 1 || $n > 60) {
                return ['ok' => false, 'erro' => "dezena fora do intervalo 01–60 ({$raw})"];
            }
            $dezenas[] = $n;
        }

        $unicas = array_values(array_unique($dezenas));
        if (count($unicas) !== count($dezenas)) {
            return ['ok' => false, 'erro' => 'há dezenas repetidas na mesma linha'];
        }

        $qtd = count($unicas);
        if ($qtd < 6 || $qtd > 20) {
            return ['ok' => false, 'erro' => "quantidade inválida ({$qtd} dezenas; permitido de 6 a 20)"];
        }

        sort($unicas);

        return ['ok' => true, 'dezenas' => $unicas];
    }

    protected function getAssinaturasExistentes(MegasenaFechamento $fechamento): array
    {
        $map = [];
        $jogos = $fechamento->jogos()->select('dezenas')->get();
        foreach ($jogos as $j) {
            $arr = $this->parseIntArray($j->dezenas);
            sort($arr);
            if (!empty($arr)) {
                $map[implode('-', $arr)] = true;
            }
        }

        return $map;
    }

    protected function calcularAcertos(array $dezenas, array $resultado): int
    {
        if (empty($resultado)) {
            return 0;
        }

        return count(array_intersect($dezenas, $resultado));
    }

    protected function parseIntArray($val): array
    {
        if (empty($val)) {
            return [];
        }
        if (is_string($val)) {
            $decoded = json_decode($val, true);
            if (is_array($decoded)) {
                return array_values(array_map('intval', $decoded));
            }
            return array_values(array_filter(array_map('intval', explode(',', $val)), fn ($n) => $n > 0));
        }
        if (is_array($val)) {
            return array_values(array_map('intval', $val));
        }

        return [];
    }
}
