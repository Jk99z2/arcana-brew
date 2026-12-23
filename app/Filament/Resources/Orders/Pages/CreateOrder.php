<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Customer;
use App\Models\Order;
use App\Support\WhatsAppOrder;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

class CreateOrder extends RegisterOrder
{
    protected static ?string $title = 'Nuevo pedido';

    protected static ?string $breadcrumb = 'Nuevo';

    /** ?cliente=ID (from Lealtad › Registrar venta) starts the order with that customer */
    public function mount(): void
    {
        $customerId = request()->integer('cliente') ?: null;
        $this->form->fill([
            'source' => 'panel',
            'payment_method' => 'efectivo',
            'customer_id' => $customerId && Customer::whereKey($customerId)->exists() ? $customerId : null,
        ]);
    }

    /** «Pegar de WhatsApp» in the list of orders opens this page with ?action=pasteWhatsApp (Filament opens it on load) */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('pasteWhatsApp')
                ->label('Pegar de WhatsApp')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->color('gray')
                ->modalHeading('Pegar de WhatsApp')
                ->modalDescription('Copia en WhatsApp el mensaje del pedido y pégalo aquí. Se arma el pedido con los precios de hoy; lo revisas y lo guardas. Lo que haya en la caja se reemplaza.')
                ->modalSubmitActionLabel('Armar pedido')
                ->schema([
                    Textarea::make('message')
                        ->label('Mensaje')
                        ->placeholder("• 2 x Latte vainilla · Vaso frío (\$80)\n\n*Total: \$80*\nCódigo de pedido: A-1221-7KM\n\nNombre: Ana\nNotas: sin azúcar")
                        ->rows(10)
                        ->required()
                        ->maxLength(WhatsAppOrder::MAX_LENGTH),
                ])
                ->action(function (array $data, Action $action) {
                    if (! $this->applyPaste((string) $data['message'])) {
                        $action->halt();
                    }
                }),
        ];
    }

    /** Fill the caja from a pasted message. False (and nothing changes) when it has no product of the menu. */
    public function applyPaste(string $message): bool
    {
        $draft = WhatsAppOrder::draft($message);

        if ($draft['lines'] === []) {
            Notification::make()
                ->danger()
                ->title('No encontré productos del menú en el mensaje')
                ->body($draft['warnings'] !== []
                    ? implode(' ', $draft['warnings'])
                    : 'Pega el mensaje completo, con las líneas que empiezan con «•», por ejemplo «• 2 x Americano · Vaso frío ($60)».')
                ->persistent()
                ->send();

            return false;
        }

        $this->lines = [];
        foreach ($draft['lines'] as $line) {
            $this->lines[(string) Str::ulid()] = $line;
        }

        $this->form->fill([
            'customer_id' => $draft['customer_id'],
            'customer_name' => $draft['customer_name'],
            'source' => 'whatsapp',
            'notes' => $draft['notes'],
            'payment_method' => 'efectivo',
        ]);
        $this->pastedCode = $draft['code'];
        $this->pasteWarnings = $draft['warnings'];
        $this->resetErrorBag();

        $notification = Notification::make()->title('Pedido armado desde WhatsApp');
        $draft['warnings'] === []
            ? $notification->success()->body('Revísalo y guárdalo.')
            : $notification->warning()->body('Revisa los avisos antes de guardar.');
        $notification->send();

        return true;
    }

    protected function existingOrder(): ?Order
    {
        return null;
    }

    /** Back to an empty caja for the next sale */
    protected function afterSave(Order $order, bool $delivered, bool $paid = false): void
    {
        $this->notifySaved($order, ($paid ? 'Entregado y pagado: ' : ($delivered ? 'Entregado, paga después: ' : 'Pedido registrado: ')).$order->code);
        $this->redirect(OrderResource::getUrl('create'));
    }
}
