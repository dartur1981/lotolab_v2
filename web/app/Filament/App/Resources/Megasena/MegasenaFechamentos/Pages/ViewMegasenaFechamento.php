<?php

namespace App\Filament\App\Resources\Megasena\MegasenaFechamentos\Pages;

use App\Filament\App\Pages\Megasena\IncluirJogosManuais;
use App\Filament\App\Resources\Megasena\MegasenaFechamentos\MegasenaFechamentoResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMegasenaFechamento extends ViewRecord
{
    protected static string $resource = MegasenaFechamentoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('incluir_jogos_manuais')
                ->label('Incluir Jogos Manuais')
                ->icon('heroicon-o-plus-circle')
                ->color('success')
                ->url(fn () => IncluirJogosManuais::getUrl(['fechamento_id' => $this->record->id])),
            EditAction::make(),
        ];
    }
}
