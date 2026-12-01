<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ExtractionTemplate;
use Illuminate\Database\Seeder;

class ExtractionTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'name' => 'Fatura',
                'slug' => 'invoice',
                'description' => 'Extrai emissor, datas, número do documento e valor total de faturas ou notas fiscais',
                'fields' => [
                    ['name' => 'invoice_number', 'type' => 'string', 'description' => 'Número da fatura ou nota fiscal', 'required' => true, 'options' => []],
                    ['name' => 'issuer_name', 'type' => 'string', 'description' => 'Nome ou razão social do emissor', 'required' => true, 'options' => []],
                    ['name' => 'issue_date', 'type' => 'date', 'description' => 'Data de emissão', 'required' => true, 'options' => []],
                    ['name' => 'due_date', 'type' => 'date', 'description' => 'Data de vencimento', 'required' => false, 'options' => []],
                    ['name' => 'total_amount', 'type' => 'number', 'description' => 'Valor total numérico sem símbolo de moeda', 'required' => true, 'options' => []],
                    ['name' => 'currency', 'type' => 'enum', 'description' => 'Moeda do documento', 'required' => true, 'options' => ['BRL', 'USD', 'EUR', 'OTHER']],
                ],
            ],
            [
                'name' => 'Currículo',
                'slug' => 'resume',
                'description' => 'Estrutura dados de contato, senioridade, stack principal e resumo profissional de currículos',
                'fields' => [
                    ['name' => 'candidate_name', 'type' => 'string', 'description' => 'Nome completo do candidato', 'required' => true, 'options' => []],
                    ['name' => 'email', 'type' => 'string', 'description' => 'Endereço de e-mail principal', 'required' => false, 'options' => []],
                    ['name' => 'seniority_level', 'type' => 'enum', 'description' => 'Nível estimado de senioridade', 'required' => true, 'options' => ['intern', 'junior', 'mid', 'senior', 'lead']],
                    ['name' => 'years_of_experience', 'type' => 'integer', 'description' => 'Anos totais de experiência profissional estimados', 'required' => false, 'options' => []],
                    ['name' => 'primary_stack', 'type' => 'string', 'description' => 'Principais tecnologias separadas por vírgula', 'required' => true, 'options' => []],
                    ['name' => 'summary', 'type' => 'string', 'description' => 'Resumo curto do perfil em 1-2 frases', 'required' => true, 'options' => []],
                ],
            ],
            [
                'name' => 'Notificação',
                'slug' => 'official-notice',
                'description' => 'Extrai órgão emissor, destinatário, protocolo, prazos e resumo de notificações ou ofícios',
                'fields' => [
                    ['name' => 'document_title', 'type' => 'string', 'description' => 'Título ou assunto principal do documento', 'required' => true, 'options' => []],
                    ['name' => 'issuer_or_authority', 'type' => 'string', 'description' => 'Órgão, empresa ou autoridade emissora', 'required' => true, 'options' => []],
                    ['name' => 'recipient_name', 'type' => 'string', 'description' => 'Nome do destinatário ou notificado', 'required' => false, 'options' => []],
                    ['name' => 'reference_number', 'type' => 'string', 'description' => 'Número de protocolo, processo ou ofício', 'required' => false, 'options' => []],
                    ['name' => 'issue_date', 'type' => 'date', 'description' => 'Data de emissão do documento', 'required' => true, 'options' => []],
                    ['name' => 'deadline_date', 'type' => 'date', 'description' => 'Data limite ou prazo para resposta/cumprimento, se houver', 'required' => false, 'options' => []],
                    ['name' => 'summary', 'type' => 'string', 'description' => 'Resumo objetivo do conteúdo em 1-2 frases', 'required' => true, 'options' => []],
                ],
            ],
        ];

        foreach ($templates as $template) {
            ExtractionTemplate::updateOrCreate(
                ['slug' => $template['slug']],
                $template,
            );
        }
    }
}