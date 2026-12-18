<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Layer;
use App\Services\CategoryGuess;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Категория по названию ОС из 1С. Названия – как в боевой базе: бренды, опечатки,
 * размеры и звездочки в конце.
 */
class CategoryGuessTest extends TestCase
{
    use RefreshDatabase;

    private function guess(string $name): string
    {
        return CategoryGuess::guess($name, Category::orderBy('sort')->get())->name;
    }

    public function test_бренды_синонимы_и_опечатки_1с(): void
    {
        $this->seed(CatalogSeeder::class);

        foreach ([
            'LENOVO ThinkPad X280 Intel Core i5-8350U 1*' => 'Компьютеры и ноутбуки',
            'Lifebook RN *1' => 'Компьютеры и ноутбуки',
            'монитор sanc m2753kj 27 fhd' => 'Компьютеры и ноутбуки',
            'Сканер Epson Perfection' => 'Принтеры и МФУ',
            'Switch 28 port Tp link' => 'Сетевое оборудование',
            'Коммутарор РоЕ 8-портовый' => 'Сетевое оборудование',
            'Wi-Fi контроллер TP-Link' => 'Сетевое оборудование',
            'Купольная видеокамера DH-IPC-HDW1230T1P*1' => 'Камеры видеонаблюдения',
            'IP видеорегистратор 8 каналов*1' => 'Камеры видеонаблюдения',
            'UPS SVC V1200-L 1200VA 3 розет' => 'Электрощиты и ИБП',
            'Бакцерицидный рециркулятор UPG-15*1' => 'Стерилизация и дезинфекция',
            'Облучатель- рециркулятор бактерицидный PHARM 03' => 'Стерилизация и дезинфекция',
            'Радиотор конвектор Electrolux EIH/Ag2-2000E 1' => 'Кондиционеры и вентиляция',
            'Тумбочка ВхШхГ 600*450*450' => 'Шкафы и стеллажи',
            'Столик  инструментальный кидни 2 полки' => 'Столы',
            'Компьютерный стол' => 'Столы',
            'Банкетка 120*36 со спинкой*1' => 'Стулья и кресла',
            'Матрас 4-х секционный *1' => 'Кушетки и кровати',
            'Диван' => 'Прочая мебель',
            'Микроволновая печь Hansa' => 'Прочее инженерное оборудование',
            'Шейкер SK-L330-PRO*1' => 'Прочее лабораторное оборудование',
            'Перфузор Perfusor compact plus 1*' => 'Прочее медицинское оборудование',
        ] as $name => $category) {
            $this->assertSame($category, $this->guess($name), $name);
        }
    }

    public function test_главное_слово_раньше_и_длинное_совпадение_главнее(): void
    {
        $this->seed(CatalogSeeder::class);

        // Раньше "функциональная" уводила кровать в функциональную диагностику.
        $this->assertSame('Кушетки и кровати', $this->guess('Кровать медицинская функциональная реанимационная 2-сек *1'));
        // "кресло коляска" длиннее "кресл".
        $this->assertSame('Прочее медицинское оборудование', $this->guess('Кресло-коляска для инвалидов'));
        $this->assertSame('Стулья и кресла', $this->guess('Кресло офисное'));
        $this->assertSame('Холодильное оборудование', $this->guess('Камера морозильная медицинская Бирюса'));
        $this->assertSame('Боксы и шкафы безопасности', $this->guess('Ламинарный шкаф А2 класса'));
    }

    public function test_не_нашлось_словами_категорий_затем_прочее(): void
    {
        $this->seed(CatalogSeeder::class);

        // Словаря нет – слова названий категорий.
        $this->assertSame('Микроскопы', $this->guess('Микроскопы учебные'));
        // Совсем ничего – категория по умолчанию.
        $this->assertSame('Прочее медицинское оборудование', $this->guess('Процедурный хим'));
    }

    public function test_без_категории_по_умолчанию_первое_прочее(): void
    {
        $layer = Layer::create(['code' => 'lab', 'name' => 'Лабораторное оборудование']);
        Category::create(['layer_id' => $layer->id, 'name' => 'Анализаторы', 'sort' => 10]);
        Category::create(['layer_id' => $layer->id, 'name' => 'Прочее лабораторное оборудование', 'sort' => 900]);

        // Словарь знает "Столы", но в базе такой категории нет – строка не работает.
        $this->assertSame('Прочее лабораторное оборудование', $this->guess('Стол письменный'));
    }
}
