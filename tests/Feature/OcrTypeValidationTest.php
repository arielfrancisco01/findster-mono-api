<?php

namespace Tests\Feature;

use App\Models\DocumentType;
use App\Models\User;
use App\Services\Ocr\DocumentReader;
use App\Services\Ocr\DocumentTypeDetector;
use App\Services\Ocr\Extractors\ExtractorRegistry;
use App\Services\Ocr\FakeOcrService;
use App\Services\Ocr\ImageRotator;
use App\Services\Ocr\MrzParser;
use App\Services\Ocr\MrzReader;
use App\Services\Ocr\OcrResult;
use App\Services\Ocr\OcrServiceInterface;
use App\Services\Ocr\TypeDetection;
use App\Services\Ocr\TypeResolution;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\MunicipalitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Reconhecimento em dois andares: 1.º validar o TIPO de documento; 2.º extrair os dados com as regras
 * próprias desse tipo. Todos os dados destes testes são inventados.
 */
class OcrTypeValidationTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MunicipalitySeeder::class);
        $this->seed(DocumentTypeSeeder::class);
        Storage::fake('local');

        // Ficheiros temporários que já existiam (de outras execuções): só interessa o que esta leitura deixar.
        $this->tmpBefore = $this->tmpFiles();
    }

    private int $tmpBefore = 0;

    // ----- Auxiliares -----

    private function type(string $slug): DocumentType
    {
        return DocumentType::with('fields')->where('slug', $slug)->firstOrFail();
    }

    private function types()
    {
        return DocumentType::with('fields')->where('is_active', true)->get();
    }

    private function ocr(array $lines): OcrResult
    {
        return (new FakeOcrService($lines))->recognize('x');
    }

    private function detector(): DocumentTypeDetector
    {
        return app(DocumentTypeDetector::class);
    }

    private function reader(OcrServiceInterface $ocr): DocumentReader
    {
        return new DocumentReader($ocr, $this->detector(), app(ExtractorRegistry::class), app(ImageRotator::class), app(MrzReader::class));
    }

    private function extract(string $slug, OcrResult $ocr): array
    {
        $type = $this->type($slug);

        return app(ExtractorRegistry::class)->for($type)->extract($ocr, $type);
    }

    /** MRZ válida (dados inventados) com os dígitos de controlo calculados. @return array{0: string, 1: string} */
    private function mrz(string $number = 'N1234567'): array
    {
        $c = fn (string $s) => MrzParser::checkDigit($s);
        $num = str_pad($number, 9, '<');
        $personal = str_repeat('<', 14);

        return [
            str_pad('PNAGOSOUZA<<MARIA<ANA', 44, '<'),
            $num.$c($num).'AGO'.'900315'.$c('900315').'F'.'320101'.$c('320101').$personal.$c($personal).'0',
        ];
    }

    private function biLines(): array
    {
        return ['REPÚBLICA DE ANGOLA', 'BILHETE DE IDENTIDADE', 'NOME COMPLETO', 'MARIA ANA SOUZA', 'FILIAÇÃO', 'JOSE SOUZA E ROSA LIMA', 'BILHETE DE IDENTIDADE N.º', '123456789LA012'];
    }

    private function cartaLines(): array
    {
        return ['CARTA DE CONDUÇÃO ANGOLA', 'DRIVING LICENCE', 'PEDRO JOSE LIMA', '987654321BE001 M 1', 'LD-123143'];
    }

    private function png(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ocr').'.png';
        file_put_contents($path, base64_decode(self::PNG));

        return $path;
    }

    /** Imagem de tamanho realista (800x600) onde cabem as coordenadas do motor simulado. */
    private function bigPng(): string
    {
        $img = imagecreatetruecolor(800, 600);
        imagefilledrectangle($img, 0, 0, 800, 600, imagecolorallocate($img, 255, 255, 255));
        $path = tempnam(sys_get_temp_dir(), 'ocr').'.png';
        imagepng($img, $path);

        return $path;
    }

    private function tmpFiles(): int
    {
        return count(glob(storage_path('app/private/ocr-tmp/*')) ?: []);
    }

    // ----- 1.º andar: validar o tipo -----

    public function test_reconhece_o_tipo_pelos_marcadores_do_proprio_documento(): void
    {
        $bi = $this->detector()->detect($this->ocr($this->biLines()), $this->types());
        $this->assertSame(TypeDetection::CONFIRMED, $bi->status);
        $this->assertSame('bilhete_identidade', $bi->primary()->slug);

        $carta = $this->detector()->detect($this->ocr($this->cartaLines()), $this->types());
        $this->assertSame('carta_conducao', $carta->primary()->slug);

        $passaporte = $this->detector()->detect($this->ocr(['PASSAPORTE / PASSPORT', 'PN AGO']), $this->types());
        $this->assertSame('passaporte', $passaporte->primary()->slug);
    }

    public function test_passaporte_reconhece_se_so_pela_linha_mrz(): void
    {
        $detection = $this->detector()->detect($this->ocr([$this->mrz()[0], $this->mrz()[1]]), $this->types());

        $this->assertSame('passaporte', $detection->primary()->slug);
    }

    public function test_uma_palavra_solta_ou_um_documento_qualquer_nao_conta(): void
    {
        foreach ([['DRIVING'], ['REPÚBLICA DE ANGOLA'], ['RECIBO DE COMPRA', 'TOTAL 25000 KZ'], []] as $lines) {
            $detection = $this->detector()->detect($this->ocr($lines), $this->types());

            $this->assertSame(TypeDetection::NONE, $detection->status, implode(' | ', $lines));
            $this->assertNull($detection->primary());
        }
    }

    public function test_tipos_inactivos_nao_sao_reconhecidos(): void
    {
        // Só os 3 tipos suportados são activos: as outras fotografias ficam sem tipo.
        $detection = $this->detector()->detect($this->ocr(['CARTÃO DE ELEITOR', 'COMISSÃO NACIONAL ELEITORAL']), $this->types());

        $this->assertSame(TypeDetection::NONE, $detection->status);
    }

    public function test_cruza_o_tipo_escolhido_com_o_que_a_fotografia_mostra(): void
    {
        $bi = $this->type('bilhete_identidade');
        $passaporte = $this->type('passaporte');
        $detection = $this->detector()->detect($this->ocr($this->biLines()), $this->types());

        $ok = $this->detector()->resolve($bi, $detection);
        $this->assertSame(TypeResolution::OK, $ok->status);
        $this->assertTrue($ok->canExtract());

        // Escolheu passaporte mas a fotografia é de um BI: não se extrai e sugere-se o tipo certo.
        $different = $this->detector()->resolve($passaporte, $detection);
        $this->assertSame(TypeResolution::DIFFERENT, $different->status);
        $this->assertFalse($different->canExtract());
        $this->assertSame('bilhete_identidade', $different->suggested->slug);

        // Sem escolha: sugere o tipo reconhecido.
        $suggested = $this->detector()->resolve(null, $detection);
        $this->assertSame(TypeResolution::SUGGESTED, $suggested->status);
        $this->assertSame('bilhete_identidade', $suggested->type->slug);
    }

    public function test_tipo_escolhido_que_nao_se_confirma_nao_extrai(): void
    {
        $none = $this->detector()->detect($this->ocr(['IMAGEM DESFOCADA']), $this->types());

        $unconfirmed = $this->detector()->resolve($this->type('bilhete_identidade'), $none);
        $this->assertSame(TypeResolution::UNCONFIRMED, $unconfirmed->status);
        $this->assertFalse($unconfirmed->canExtract());

        $this->assertSame(TypeResolution::UNRECOGNISED, $this->detector()->resolve(null, $none)->status);
    }

    public function test_varios_documentos_sem_tipo_escolhido_pede_ao_utilizador(): void
    {
        $detection = $this->detector()->detect($this->ocr([...$this->biLines(), ...$this->cartaLines()]), $this->types());

        $this->assertSame(TypeDetection::SEVERAL, $detection->status);

        $resolution = $this->detector()->resolve(null, $detection);
        $this->assertSame(TypeResolution::SEVERAL, $resolution->status);
        $this->assertFalse($resolution->canExtract());
        $this->assertCount(2, $resolution->candidates);
    }

    public function test_faixas_verticais_separam_dois_documentos_na_mesma_fotografia(): void
    {
        $detection = $this->detector()->detect($this->ocr([...$this->biLines(), ...$this->cartaLines()]), $this->types());

        [$biFrom, $biTo] = $detection->bandFor($this->type('bilhete_identidade'));
        [$cartaFrom, $cartaTo] = $detection->bandFor($this->type('carta_conducao'));

        $this->assertSame(0.0, $biFrom);            // o de cima começa no topo da imagem
        $this->assertSame($cartaFrom, $biTo);        // e acaba onde começa o de baixo
        $this->assertGreaterThan(0.0, $cartaFrom);
        $this->assertNull($cartaTo);                 // o de baixo vai até ao fim

        // Com um só documento não há faixas.
        $single = $this->detector()->detect($this->ocr($this->biLines()), $this->types());
        $this->assertSame([null, null], $single->bandFor($this->type('bilhete_identidade')));
    }

    // ----- 2.º andar: extrair com as regras de cada tipo -----

    public function test_bi_extrai_so_nome_e_numero_e_o_nome_nao_engole_a_filiacao(): void
    {
        $out = $this->extract('bilhete_identidade', $this->ocr($this->biLines()));

        $this->assertSame('Maria Ana Souza', $out['nome']['value']);
        $this->assertSame('123456789LA012', $out['numero']['value']);

        // A filiação já não é um dado extraído, mas o seu rótulo continua a marcar o fim do nome.
        $this->assertSame(['nome', 'numero'], array_keys($out));
        $this->assertStringNotContainsString('Rosa', $out['nome']['value']);
    }

    public function test_bi_limpa_pontuacao_perdida_no_nome(): void
    {
        $out = $this->extract('bilhete_identidade', $this->ocr(['BILHETE DE IDENTIDADE', 'NOME COMPLETO', 'AMADEU FRANCISCO', 'DA, SILVA DANGE', 'FILIAÇÃO', '123456789LA012']));

        $this->assertSame('Amadeu Francisco Da Silva Dange', $out['nome']['value']);
    }

    public function test_todos_os_tipos_so_extraem_nome_e_numero(): void
    {
        // Mesmo que a fotografia mostre outros dados (nascimento, validade, nacionalidade...), só interessam os comuns.
        $extra = ['NASCIMENTO 15/03/1990', 'VALIDADE 01/01/2032', 'NACIONALIDADE ANGOLANA'];

        $cases = [
            'bilhete_identidade' => [...$this->biLines(), ...$extra],
            'carta_conducao' => [...$this->cartaLines(), ...$extra],
        ];

        foreach ($cases as $slug => $lines) {
            $this->assertEqualsCanonicalizing(['nome', 'numero'], array_keys($this->extract($slug, $this->ocr($lines))), $slug);
        }

        $passaporte = $this->ocr(['PASSAPORTE / PASSPORT', 'PN AGO', 'SOUZA', 'MARIA ANA', ...$extra])->withMrzLines($this->mrz());
        $this->assertEqualsCanonicalizing(['nome', 'numero'], array_keys($this->extract('passaporte', $passaporte)));

        foreach (['bilhete_identidade', 'passaporte', 'carta_conducao'] as $slug) {
            $this->assertSame(['nome', 'numero'], $this->type($slug)->fields->pluck('key')->sort()->values()->all(), $slug);
        }
    }

    public function test_bi_encontra_o_numero_pelo_formato_mesmo_sem_rotulo(): void
    {
        $out = $this->extract('bilhete_identidade', $this->ocr(['BILHETE DE IDENTIDADE', 'NOME COMPLETO', 'MARIA ANA SOUZA', 'RUIDO', '123456789LA012']));

        $this->assertSame('123456789LA012', $out['numero']['value']);
    }

    public function test_passaporte_usa_a_mrz_confirmada_pelos_digitos_de_controlo(): void
    {
        $ocr = $this->ocr(['REPÚBLICA DE ANGOLA', 'PASSAPORTE / PASSPORT'])->withMrzLines($this->mrz());

        $out = $this->extract('passaporte', $ocr);

        $this->assertSame('N1234567', $out['numero']['value']);
        $this->assertGreaterThanOrEqual(0.9, $out['numero']['confidence']);
        $this->assertSame('Maria Ana Souza', $out['nome']['value']);
        $this->assertGreaterThanOrEqual(0.85, $out['nome']['confidence']); // MRZ lida por inteiro
    }

    public function test_passaporte_sem_mrz_usa_a_zona_visual(): void
    {
        $out = $this->extract('passaporte', $this->ocr([
            'REPÚBLICA DE ANGOLA', 'PASSAPORTE / PASSPORT N1234567', 'PN AGO', 'SOUZA', 'MARIA ANA', 'ANGOLANA',
            '15 MAR /MAR 1990', '01 JAN /JAN 2032',
        ]));

        $this->assertSame('N1234567', $out['numero']['value']);
        $this->assertSame('Maria Ana Souza', $out['nome']['value']);
    }

    public function test_passaporte_com_mrz_truncada_so_aproveita_o_que_valida(): void
    {
        [, $line2] = $this->mrz();

        // Perdeu-se o início da linha 2 (onde está o número): não se inventa e o número vem da zona visual.
        $ocr = $this->ocr(['PASSAPORTE / PASSPORT N1234567', 'PN AGO', 'SOUZA', 'MARIA ANA'])->withMrzLines([substr($line2, 10)]);
        $out = $this->extract('passaporte', $ocr);

        $this->assertSame('N1234567', $out['numero']['value']);
    }

    public function test_passaporte_nao_inventa_o_que_nao_le(): void
    {
        $out = $this->extract('passaporte', $this->ocr(['PASSAPORTE / PASSPORT']));

        $this->assertArrayNotHasKey('numero', $out);
    }

    public function test_carta_extrai_o_numero_da_carta_e_nao_o_do_bi(): void
    {
        $out = $this->extract('carta_conducao', $this->ocr($this->cartaLines()));

        $this->assertSame('LD-123143', $out['numero']['value']);
        $this->assertSame('Pedro Jose Lima', $out['nome']['value']);
        $this->assertLessThanOrEqual(0.75, $out['nome']['confidence']); // deduzido pela posição: o utilizador revê
    }

    public function test_carta_sem_numero_da_carta_nao_usa_o_numero_do_bi(): void
    {
        // O cartão tem o número do BI do titular, que NÃO é o identificador da carta.
        $out = $this->extract('carta_conducao', $this->ocr(['CARTA DE CONDUÇÃO ANGOLA', 'DRIVING LICENCE', 'PEDRO JOSE LIMA', '987654321BE001 M 1']));

        $this->assertArrayNotHasKey('numero', $out);
        $this->assertSame('Pedro Jose Lima', $out['nome']['value']);
    }

    public function test_carta_aceita_prefixo_de_tres_letras_e_cinco_algarismos(): void
    {
        $three = $this->extract('carta_conducao', $this->ocr(['CARTA DE CONDUÇÃO', 'DRIVING LICENCE', 'PEDRO JOSE LIMA', 'LDA 123143']));
        $five = $this->extract('carta_conducao', $this->ocr(['CARTA DE CONDUÇÃO', 'DRIVING LICENCE', 'PEDRO JOSE LIMA', 'BG-70894']));

        $this->assertSame('LDA-123143', $three['numero']['value']);
        $this->assertSame('BG-70894', $five['numero']['value']);
    }

    // ----- Leitor: os dois andares juntos -----

    public function test_leitor_so_le_o_documento_escolhido_quando_ha_dois_na_fotografia(): void
    {
        $reader = $this->reader(new FakeOcrService([...$this->biLines(), ...$this->cartaLines()]));

        $bi = $reader->read('x', $this->type('bilhete_identidade'), $this->types());
        $this->assertSame(TypeResolution::OK, $bi->resolution->status);
        $this->assertSame('123456789LA012', $bi->suggestions['numero']['value']);
        $this->assertSame('Maria Ana Souza', $bi->suggestions['nome']['value']);

        $carta = $reader->read('x', $this->type('carta_conducao'), $this->types());
        $this->assertSame('LD-123143', $carta->suggestions['numero']['value']);
        $this->assertSame('Pedro Jose Lima', $carta->suggestions['nome']['value']);

        // Sem tipo escolhido não se extrai nada às cegas.
        $none = $reader->read('x', null, $this->types());
        $this->assertSame(TypeResolution::SEVERAL, $none->resolution->status);
        $this->assertSame([], $none->suggestions);
    }

    public function test_leitor_recusa_extrair_quando_o_tipo_escolhido_e_outro(): void
    {
        $read = $this->reader(new FakeOcrService($this->biLines()))->read('x', $this->type('passaporte'), $this->types());

        $this->assertSame(TypeResolution::DIFFERENT, $read->resolution->status);
        $this->assertSame([], $read->suggestions);
    }

    public function test_leitor_endireita_uma_fotografia_rodada_e_limpa_os_ficheiros_temporarios(): void
    {
        if (! app(ImageRotator::class)->available()) {
            $this->markTestSkipped('A extensão GD não está activa no PHP.');
        }

        // Motor que só consegue ler a fotografia quando ela foi rodada 270°.
        $ocr = new class($this->biLines()) implements OcrServiceInterface
        {
            public function __construct(private array $lines) {}

            public function name(): string
            {
                return 'rotacao';
            }

            public function recognize(string $absolutePath): OcrResult
            {
                return (new FakeOcrService(str_contains($absolutePath, 'rot270') ? $this->lines : ['IMAGEM ILEGIVEL']))->recognize($absolutePath);
            }
        };

        $read = $this->reader($ocr)->read($this->png(), null, $this->types());

        $this->assertSame(270, $read->rotation);
        $this->assertSame(TypeResolution::SUGGESTED, $read->resolution->status);
        $this->assertSame('123456789LA012', $read->suggestions['numero']['value']);
        $this->assertSame($this->tmpBefore, $this->tmpFiles(), 'As cópias rodadas têm de ser apagadas.');
    }

    public function test_leitor_nao_roda_quando_o_tipo_ja_foi_reconhecido(): void
    {
        $read = $this->reader(new FakeOcrService($this->biLines()))->read($this->png(), null, $this->types());

        $this->assertSame(0, $read->rotation);
        $this->assertSame($this->tmpBefore, $this->tmpFiles());
    }

    public function test_fotografia_que_nao_e_documento_nao_extrai_nada_nem_deixa_lixo(): void
    {
        $read = $this->reader(new FakeOcrService(['RECIBO DE COMPRA', 'TOTAL 25000 KZ']))->read($this->png(), null, $this->types());

        $this->assertSame(TypeResolution::UNRECOGNISED, $read->resolution->status);
        $this->assertSame([], $read->suggestions);
        $this->assertSame(0, $read->rotation);
        $this->assertSame($this->tmpBefore, $this->tmpFiles());
    }

    // ----- Leitura dedicada da MRZ: nunca pode impedir a leitura normal -----

    public function test_leitura_dedicada_da_mrz_so_existe_com_o_tesseract(): void
    {
        config(['ocr.driver' => 'fake']);

        $ocr = $this->ocr(['REPÚBLICA DE ANGOLA', ...$this->mrz()]);

        $this->assertFalse(app(MrzReader::class)->available());
        $this->assertSame([], app(MrzReader::class)->read($this->png(), $ocr));
    }

    public function test_leitura_dedicada_falha_em_silencio_sem_o_binario_e_sem_deixar_lixo(): void
    {
        if (! app(ImageRotator::class)->available()) {
            $this->markTestSkipped('A extensão GD não está activa no PHP.');
        }

        config(['ocr.driver' => 'tesseract', 'ocr.drivers.tesseract.binary' => '/nao/existe/tesseract']);

        $ocr = $this->ocr(['REPÚBLICA DE ANGOLA', ...$this->mrz()]);

        // Imagem de tamanho realista: chega a tentar a leitura e falha por o binário não existir.
        $this->assertSame([], app(MrzReader::class)->read($this->bigPng(), $ocr));
        $this->assertSame($this->tmpBefore, $this->tmpFiles());

        // E o leitor completo continua a funcionar com as linhas da leitura geral.
        $read = $this->reader(new FakeOcrService(['PASSAPORTE / PASSPORT', ...$this->mrz()]))->read($this->png(), $this->type('passaporte'), $this->types());
        $this->assertSame('N1234567', $read->suggestions['numero']['value']);
    }

    public function test_recorte_fora_dos_limites_da_imagem_e_ignorado_sem_crashar(): void
    {
        if (! app(ImageRotator::class)->available()) {
            $this->markTestSkipped('A extensão GD não está activa no PHP.');
        }

        config(['ocr.driver' => 'tesseract', 'ocr.drivers.tesseract.binary' => '/nao/existe/tesseract']);

        // Coordenadas (y de centenas) numa imagem de 1x1: não pode tentar recortar.
        $this->assertSame([], app(MrzReader::class)->read($this->png(), $this->ocr(['REPÚBLICA DE ANGOLA', 'PASSAPORTE', ...$this->mrz()])));
        $this->assertSame($this->tmpBefore, $this->tmpFiles());
    }

    public function test_sem_linhas_de_mrz_na_leitura_geral_nao_se_tenta_a_leitura_dedicada(): void
    {
        config(['ocr.driver' => 'tesseract', 'ocr.drivers.tesseract.binary' => '/nao/existe/tesseract']);

        $this->assertSame([], app(MrzReader::class)->read($this->png(), $this->ocr(['PASSAPORTE / PASSPORT', 'MARIA ANA SOUZA'])));
    }

    public function test_as_linhas_da_mrz_ficam_ao_separar_dois_documentos_e_nao_se_guardam(): void
    {
        $ocr = $this->ocr([...$this->biLines(), ...$this->cartaLines()])->withMrzLines($this->mrz());

        $this->assertSame($this->mrz(), $ocr->restrictToBand(0.0, 300.0)->mrzLines);
        $this->assertArrayNotHasKey('mrzLines', $ocr->toArray()); // são dados pessoais lidos à parte: não se persistem
    }

    // ----- Pela API -----

    private function draftWithImage(array $body = ['kind' => 'found']): string
    {
        Sanctum::actingAs(User::factory()->create());
        $code = $this->postJson('/api/v1/documents', $body)->assertCreated()->json('data.document.code');

        $this->post("/api/v1/documents/{$code}/image", [
            'image' => UploadedFile::fake()->createWithContent('doc.png', base64_decode(self::PNG)),
        ], ['Accept' => 'application/json'])->assertCreated();

        return $code;
    }

    private function bindOcr(array $lines): void
    {
        $this->app->bind(OcrServiceInterface::class, fn () => new FakeOcrService($lines));
    }

    public function test_api_sem_tipo_escolhido_sugere_o_tipo_reconhecido(): void
    {
        $this->bindOcr($this->biLines());
        $code = $this->draftWithImage();

        $response = $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $response->assertJsonPath('data.process.type_status', 'sugerido')
            ->assertJsonPath('data.process.suggested_type.slug', 'bilhete_identidade')
            ->assertJsonPath('data.process.rotation', 0);
        $this->assertContains('numero', collect($response->json('data.process.suggestions'))->pluck('key')->all());
    }

    public function test_api_tipo_escolhido_diferente_do_da_fotografia_nao_extrai(): void
    {
        $this->bindOcr($this->biLines());
        $code = $this->draftWithImage(['kind' => 'found', 'document_type_id' => $this->type('passaporte')->id]);

        $response = $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $response->assertJsonPath('data.process.type_status', 'tipo_diferente')
            ->assertJsonPath('data.process.suggested_type.slug', 'bilhete_identidade')
            ->assertJsonCount(0, 'data.process.suggestions');
        $this->assertContains('tipo_diferente', collect($response->json('data.process.warnings'))->pluck('code')->all());
    }

    public function test_api_varios_documentos_pede_para_escolher_o_tipo(): void
    {
        $this->bindOcr([...$this->biLines(), ...$this->cartaLines()]);
        $code = $this->draftWithImage();

        $response = $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $response->assertJsonPath('data.process.type_status', 'varios_documentos')->assertJsonCount(0, 'data.process.suggestions');
        $this->assertEqualsCanonicalizing(
            ['bilhete_identidade', 'carta_conducao'],
            collect($response->json('data.process.candidates'))->pluck('slug')->all()
        );
        $this->assertContains('varios_documentos', collect($response->json('data.process.warnings'))->pluck('code')->all());
    }

    public function test_api_fotografia_que_nao_e_documento_nao_sugere_nada(): void
    {
        $this->bindOcr(['RECIBO DE COMPRA', 'TOTAL 25000 KZ']);
        $code = $this->draftWithImage();

        $response = $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $response->assertJsonPath('data.process.type_status', 'tipo_nao_reconhecido')->assertJsonCount(0, 'data.process.suggestions');
        $this->assertNull($response->json('data.process.suggested_type'));
    }

    public function test_api_escolher_o_tipo_com_dois_documentos_extrai_so_esse(): void
    {
        $this->bindOcr([...$this->biLines(), ...$this->cartaLines()]);
        $code = $this->draftWithImage(['kind' => 'found', 'document_type_id' => $this->type('carta_conducao')->id]);

        $response = $this->postJson("/api/v1/documents/{$code}/ocr", ['consent' => true])->assertOk();

        $response->assertJsonPath('data.process.type_status', 'confirmado');
        $numero = collect($response->json('data.process.suggestions'))->firstWhere('key', 'numero');
        $this->assertSame('LD-123143', $numero['value']);
    }
}
