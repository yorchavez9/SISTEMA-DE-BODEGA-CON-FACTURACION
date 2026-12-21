<?php

namespace Tests\Feature;

use App\Support\Respaldo\Respaldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class RespaldoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Sin transacción de prueba: mysqldump debe ver los datos.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = [];

    private string $carpeta;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->carpeta = sys_get_temp_dir().'/respaldo-prueba-'.uniqid();
        $this->base = DB::getDatabaseName().'_restaurada';
        config(['respaldo.ruta' => "{$this->carpeta}/copias", 'respaldo.clave' => 'clave "de" prueba']);
        // El sistema de prueba no debe copiar los archivos reales de este equipo.
        $this->app->useStoragePath("{$this->carpeta}/storage");
        File::ensureDirectoryExists(storage_path('app/private/comprobantes'));
        File::put(storage_path('app/private/comprobantes/ñandú.xml'), '<Invoice/>');
        DB::statement("DROP DATABASE IF EXISTS `{$this->base}`");
    }

    protected function tearDown(): void
    {
        DB::table('marcas')->delete();
        DB::statement("DROP DATABASE IF EXISTS `{$this->base}`");
        File::deleteDirectory($this->carpeta);

        parent::tearDown();
    }

    public function test_una_copia_se_restaura_identica_y_no_pisa_nada(): void
    {
        DB::table('marcas')->insert(['nombre' => "D'Onofrio \\ ñ 😀", 'created_at' => now(), 'updated_at' => now()]);
        $respaldo = app(Respaldo::class);
        $this->assertNull($respaldo->ultimo());

        $ruta = $respaldo->crear();
        $this->assertTrue($respaldo->ultimo()?->isToday());
        $this->assertSame([basename($ruta)], array_map(basename(...), glob("{$this->carpeta}/copias/*") ?: []));

        $this->artisan('respaldo:restaurar', ['archivo' => $ruta, 'base' => $this->base, 'carpeta' => "{$this->carpeta}/nueva"])->assertSuccessful();

        $tablas = fn (string $base): array => array_map(fn (object $tabla): string => $tabla->nombre, DB::select('select table_name as nombre from information_schema.tables where table_schema = ? order by table_name', [$base]));
        $this->assertSame($tablas(DB::getDatabaseName()), $tablas($this->base));

        foreach ($tablas($this->base) as $tabla) {
            $suma = fn (string $base): mixed => DB::selectOne("CHECKSUM TABLE `{$base}`.`{$tabla}`")->Checksum;
            $this->assertSame($suma(DB::getDatabaseName()), $suma($this->base), $tabla);
        }

        $this->assertSame('<Invoice/>', File::get("{$this->carpeta}/nueva/archivos/comprobantes/ñandú.xml"));
        $this->assertFileDoesNotExist("{$this->carpeta}/nueva/base.sql");

        $this->assertThrows(fn () => $respaldo->restaurar($ruta, $this->base, "{$this->carpeta}/otra"), RuntimeException::class, 'no está vacía');
    }

    public function test_sin_la_clave_no_se_abre_y_las_antiguas_se_borran(): void
    {
        File::ensureDirectoryExists("{$this->carpeta}/copias");
        File::put($vieja = "{$this->carpeta}/copias/respaldo-20200101-020000.zip", 'x');
        File::put($ajeno = "{$this->carpeta}/copias/respaldo-notas.zip", 'x');

        $ruta = app(Respaldo::class)->crear();
        $this->assertFileDoesNotExist($vieja);
        $this->assertFileExists($ajeno);

        config(['respaldo.clave' => 'otra']);
        $this->assertThrows(fn () => app(Respaldo::class)->restaurar($ruta, $this->base, "{$this->carpeta}/nueva"), RuntimeException::class);
    }

    public function test_un_fallo_no_deja_una_copia_a_medias(): void
    {
        config(['respaldo.mysql' => null, 'database.connections.mysql.password' => 'incorrecta']);
        $conexion = DB::connection();
        (fn () => $this->config['password'] = 'incorrecta')->call($conexion);

        $this->assertThrows(fn () => app(Respaldo::class)->crear());
        $this->assertSame([], glob("{$this->carpeta}/copias/*") ?: []);
    }
}
