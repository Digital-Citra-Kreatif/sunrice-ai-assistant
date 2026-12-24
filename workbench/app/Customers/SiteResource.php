<?php

declare(strict_types=1);

namespace Workbench\App\Customers;

use Sunrice\Admin\Resources\Forms\Form;
use Sunrice\Admin\Resources\Forms\TextInput;
use Sunrice\Admin\Resources\Tables\Column;
use Sunrice\Admin\Resources\Tables\Table;
use Sunrice\Saas\CustomerResource;

final class SiteResource extends CustomerResource
{
    protected static string $model = Site::class;

    public static function form(Form $form): Form
    {
        return $form->schema([self::workspaceField(), TextInput::make('name')->required()]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([Column::make('name')->searchable(), self::workspaceColumn()]);
    }
}
