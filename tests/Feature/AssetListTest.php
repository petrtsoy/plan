<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\Role;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Layer;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Список единиц учета: поиск, фильтры и нерасставленные на странице этажа без лимита. */
class AssetListTest extends TestCase
{
    use RefreshDatabase;

    public function test_список_ищет_и_фильтрует(): void
    {
        $room = $this->room();
        $office = $room->floor->building->office;
        $other = Office::create(['hr_id' => 2, 'name' => 'Филиал 2']);
        $layer = Layer::create(['code' => 'it', 'name' => 'ИТ']);
        $pc = Category::create(['layer_id' => $layer->id, 'name' => 'Компьютеры и ноутбуки']);
        $ups = Category::create(['layer_id' => $layer->id, 'name' => 'Электрощиты и ИБП']);

        Asset::create(['category_id' => $pc->id, 'office_id' => $office->id, 'name' => 'Ноутбук Lenovo',
            'accounting_name' => 'LENOVO ThinkPad X280', 'inventory_number' => '000000777']);
        Asset::create(['category_id' => $ups->id, 'office_id' => $office->id, 'name' => 'ИБП в серверной',
            'room_id' => $room->id, 'floor_id' => $room->floor_id, 'x' => 1, 'y' => 1]);
        Asset::create(['category_id' => $pc->id, 'office_id' => $other->id, 'name' => 'Моноблок HP']);
        Asset::create(['category_id' => $pc->id, 'office_id' => $office->id, 'name' => 'Старый ноутбук',
            'status' => AssetStatus::WrittenOff, 'written_off_at' => '2025-01-01']);

        // Смотреть список могут все роли.
        $this->actingAs(User::factory()->role(Role::Viewer)->create());

        $this->get('/assets')->assertOk()
            ->assertSee('Ноутбук Lenovo')->assertSee('ИБП в серверной')->assertSee('Моноблок HP')
            // Списанные по умолчанию скрыты.
            ->assertDontSee('Старый ноутбук');

        // Поиск – и по наименованию по учету, и по инвентарному номеру.
        $this->get('/assets?q=ThinkPad')->assertSee('Ноутбук Lenovo')->assertDontSee('Моноблок HP');
        $this->get('/assets?q=0777')->assertSee('Ноутбук Lenovo')->assertDontSee('ИБП в серверной');

        $this->get('/assets?placement=unplaced')->assertSee('Ноутбук Lenovo')->assertDontSee('ИБП в серверной');
        $this->get('/assets?placement=placed')->assertSee('ИБП в серверной')->assertDontSee('Ноутбук Lenovo');
        $this->get("/assets?office_id={$other->id}")->assertSee('Моноблок HP')->assertDontSee('Ноутбук Lenovo');
        $this->get("/assets?category_id={$ups->id}")->assertSee('ИБП в серверной')->assertDontSee('Ноутбук Lenovo');
        $this->get('/assets?status=all')->assertSee('Старый ноутбук');
        $this->get('/assets?status=written_off')->assertSee('Старый ноутбук')->assertDontSee('Ноутбук Lenovo');
    }

    public function test_на_этаже_все_нерасставленные_филиала_без_лимита(): void
    {
        $room = $this->room();
        $office = $room->floor->building->office;
        $category = Category::create(['layer_id' => Layer::create(['code' => 'f', 'name' => 'Мебель'])->id, 'name' => 'Столы']);
        $rows = [];
        for ($i = 1; $i <= 520; $i++) {
            $rows[] = ['category_id' => $category->id, 'office_id' => $office->id, 'name' => sprintf('Стол %03d', $i),
                'status' => AssetStatus::InUse->value, 'qr_code' => 'q'.$i, 'created_at' => now(), 'updated_at' => now()];
        }
        Asset::insert($rows);

        $this->actingAs(User::factory()->role(Role::Engineer)->create());

        // Из 1С в филиал заводятся тысячи: прежний лимит в 500 прятал хвост списка.
        // Данные плана уходят в страницу JSON-ом, кириллица там экранирована.
        $this->get("/floors/{$room->floor_id}")->assertOk()->assertSee(trim(json_encode('Стол 520'), '"'), false);
    }
}
