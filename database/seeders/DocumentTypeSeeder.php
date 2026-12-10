<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class DocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $nome = [
            'key' => 'nome', 'label' => 'Nome completo', 'kind' => 'text', 'required' => true,
            'labels' => ['nome completo', 'nome', 'name'],
            'max_lines' => 3, // o nome pode vir repartido por 2 ou 3 linhas
        ];
        $numero = [
            'key' => 'numero', 'label' => 'Número do documento', 'kind' => 'text', 'identifier' => true,
            'labels' => ['numero do documento', 'numero', 'n o', 'no'],
        ];
        // Formato do BI angolano: 9 dígitos + 2 letras + 3 dígitos. A CONFIRMAR com documentos reais.
        $numeroBi = array_merge($numero, [
            'labels' => array_merge(['bilhete de identidade n o'], $numero['labels']),
            'pattern' => '/\d{9}[A-Z]{2}\d{3}/',
        ]);

        $types = [
            [
                'slug' => 'bilhete_identidade', 'name' => 'Bilhete de Identidade',
                'keywords' => ['bilhete de identidade'],
                'fields' => [
                    $nome, $numeroBi,
                    ['key' => 'data_nascimento', 'label' => 'Data de nascimento', 'kind' => 'date', 'labels' => ['data de nascimento', 'data nasc', 'nascimento', 'nascido em']],
                    ['key' => 'filiacao', 'label' => 'Filiação', 'kind' => 'text', 'labels' => ['filiacao', 'filho de'], 'max_lines' => 6],
                ],
                'questions' => [
                    'Em que data nasceu o titular?',
                    'Qual é o nome do pai ou da mãe do titular?',
                    'Descreva uma característica visível do documento (dobras, assinaturas, carimbos).',
                ],
            ],
            [
                'slug' => 'passaporte', 'name' => 'Passaporte',
                'keywords' => ['passaporte', 'passport'],
                'fields' => [
                    $nome, $numero,
                    ['key' => 'nacionalidade', 'label' => 'Nacionalidade', 'kind' => 'text', 'labels' => ['nacionalidade', 'nationality']],
                    ['key' => 'validade', 'label' => 'Data de validade', 'kind' => 'date', 'labels' => ['data de validade', 'validade', 'valido ate', 'date of expiry']],
                ],
                'questions' => [
                    'Qual é a data de validade do passaporte?',
                    'Em que data nasceu o titular?',
                    'Descreva uma característica visível do documento (capa, carimbos, vistos).',
                ],
            ],
            [
                'slug' => 'carta_conducao', 'name' => 'Carta de condução',
                'keywords' => ['carta de conducao'],
                'fields' => [
                    $nome, $numero,
                    ['key' => 'categoria', 'label' => 'Categoria', 'kind' => 'text', 'labels' => ['categoria', 'cat']],
                    ['key' => 'data_emissao', 'label' => 'Data de emissão', 'kind' => 'date', 'labels' => ['data de emissao', 'emissao', 'emitido em']],
                ],
                'questions' => [
                    'Qual é a categoria da carta?',
                    'Em que ano foi emitida a carta?',
                    'Descreva uma característica visível do documento.',
                ],
            ],
            [
                'slug' => 'cartao_eleitor', 'name' => 'Cartão de eleitor',
                'keywords' => ['cartao de eleitor'],
                'fields' => [
                    $nome, $numero,
                    ['key' => 'data_nascimento', 'label' => 'Data de nascimento', 'kind' => 'date', 'labels' => ['data de nascimento', 'data nasc', 'nascimento']],
                ],
                'questions' => [
                    'Em que data nasceu o titular?',
                    'Em que município está registado o eleitor?',
                    'Descreva uma característica visível do documento.',
                ],
            ],
            [
                'slug' => 'cartao_profissional', 'name' => 'Cartão de identificação profissional',
                'keywords' => ['cartao profissional', 'identificacao profissional'],
                'fields' => [
                    $nome, $numero,
                    ['key' => 'entidade_emissora', 'label' => 'Entidade emissora', 'kind' => 'text', 'labels' => ['entidade emissora', 'emitido por']],
                ],
                'questions' => [
                    'Qual é a entidade que emitiu o cartão?',
                    'Qual é a profissão ou função do titular?',
                    'Descreva uma característica visível do documento.',
                ],
            ],
            [
                'slug' => 'outro', 'name' => 'Outro documento de identificação',
                'keywords' => [],
                'fields' => [$nome, $numero],
                'questions' => [
                    'Qual é a entidade que emitiu o documento?',
                    'Descreva uma característica visível do documento.',
                ],
            ],
        ];

        foreach ($types as $index => $data) {
            $type = DocumentType::updateOrCreate(
                ['slug' => $data['slug']],
                [
                    'name' => $data['name'],
                    'is_active' => true,
                    'sort_order' => $index + 1,
                    'ocr_keywords' => $data['keywords'] ?? [],
                ]
            );

            foreach ($data['fields'] as $i => $field) {
                $type->fields()->updateOrCreate(['key' => $field['key']], [
                    'label' => $field['label'],
                    'kind' => $field['kind'],
                    'is_required' => $field['required'] ?? false,
                    'is_identifier' => $field['identifier'] ?? false,
                    'is_sensitive' => true,
                    'sort_order' => $i + 1,
                    'ocr_labels' => $field['labels'] ?? [],
                    'ocr_pattern' => $field['pattern'] ?? null,
                    'ocr_max_lines' => $field['max_lines'] ?? 1,
                ]);
            }

            foreach ($data['questions'] as $i => $question) {
                $type->questions()->updateOrCreate(['question' => $question], [
                    'sort_order' => $i + 1,
                    'is_active' => true,
                ]);
            }
        }
    }
}
