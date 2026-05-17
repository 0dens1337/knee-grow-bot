<?php

namespace App\Filament\Resources;

use App\Enums\NoteClef;
use App\Enums\NoteName;
use App\Filament\Resources\NoteResource\Pages\CreateNote;
use App\Filament\Resources\NoteResource\Pages\EditNote;
use App\Filament\Resources\NoteResource\Pages\ListNotes;
use App\Models\Note;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class NoteResource extends Resource
{
    protected static ?string $model = Note::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMusicalNote;

    protected static ?string $recordTitleAttribute = 'display_name';

    public static function getModelLabel(): string
    {
        return 'нота';
    }

    public static function getPluralModelLabel(): string
    {
        return 'ноты';
    }

    public static function getNavigationLabel(): string
    {
        return 'Ноты';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Нота')
                    ->schema([
                        Select::make('clef')
                            ->label('Ключ')
                            ->options(NoteClef::options())
                            ->required()
                            ->native(false),
                        Select::make('name')
                            ->label('Название ноты')
                            ->options(NoteName::options())
                            ->required()
                            ->native(false),
                        FileUpload::make('image_path')
                            ->label('Картинка')
                            ->disk('public')
                            ->directory('notes')
                            ->image()
                            ->imageEditor()
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Активна')
                            ->default(true)
                            ->required(),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image_path')
                    ->label('Картинка')
                    ->disk('public')
                    ->square(),
                TextColumn::make('display_name')
                    ->label('Нота')
                    ->searchable(),
                TextColumn::make('clef_label')
                    ->label('Ключ'),
                IconColumn::make('is_active')
                    ->label('Активна')
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->label('Обновлена')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNotes::route('/'),
            'create' => CreateNote::route('/create'),
            'edit' => EditNote::route('/{record}/edit'),
        ];
    }
}
