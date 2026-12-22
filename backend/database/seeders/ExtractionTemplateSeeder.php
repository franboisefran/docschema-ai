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
            [
                'name' => 'Artigo científico',
                'slug' => 'scientific-article',
                'description' => 'Extrai título, autores, ano, metodologia, palavras-chave e principais conclusões de papers',
                'fields' => [
                    ['name' => 'title', 'type' => 'string', 'description' => 'Título completo do artigo', 'required' => true, 'options' => []],
                    ['name' => 'authors', 'type' => 'string', 'description' => 'Autores separados por vírgula', 'required' => true, 'options' => []],
                    ['name' => 'publication_year', 'type' => 'integer', 'description' => 'Ano de publicação', 'required' => false, 'options' => []],
                    ['name' => 'research_area', 'type' => 'string', 'description' => 'Área de conhecimento ou disciplina principal', 'required' => true, 'options' => []],
                    ['name' => 'methodology', 'type' => 'string', 'description' => 'Breve descrição da metodologia utilizada', 'required' => false, 'options' => []],
                    ['name' => 'keywords', 'type' => 'string', 'description' => 'Palavras-chave separadas por vírgula', 'required' => false, 'options' => []],
                    ['name' => 'key_findings', 'type' => 'string', 'description' => 'Principais resultados ou conclusões em 2-3 frases', 'required' => true, 'options' => []],
                ],
            ],
            [
                'name' => 'Contrato',
                'slug' => 'contract',
                'description' => 'Identifica partes envolvidas, objeto, vigência, valores e condições de reajuste ou rescisão',
                'fields' => [
                    ['name' => 'contractor_name', 'type' => 'string', 'description' => 'Nome ou razão social da parte contratante', 'required' => true, 'options' => []],
                    ['name' => 'contracted_name', 'type' => 'string', 'description' => 'Nome ou razão social da parte contratada', 'required' => true, 'options' => []],
                    ['name' => 'contract_object', 'type' => 'string', 'description' => 'Objeto principal do contrato em 1-2 frases', 'required' => true, 'options' => []],
                    ['name' => 'start_date', 'type' => 'date', 'description' => 'Data de início da vigência', 'required' => false, 'options' => []],
                    ['name' => 'end_date', 'type' => 'date', 'description' => 'Data de término da vigência, se determinada', 'required' => false, 'options' => []],
                    ['name' => 'contract_value', 'type' => 'number', 'description' => 'Valor total ou mensal numérico sem símbolo de moeda', 'required' => false, 'options' => []],
                    ['name' => 'adjustment_index', 'type' => 'enum', 'description' => 'Índice de reajuste previsto', 'required' => false, 'options' => ['IPCA', 'IGP-M', 'INPC', 'NONE', 'OTHER']],
                    ['name' => 'termination_summary', 'type' => 'string', 'description' => 'Resumo das regras de rescisão ou multa', 'required' => false, 'options' => []],
                ],
            ],
            [
                'name' => 'Edital',
                'slug' => 'public-notice',
                'description' => 'Estrutura órgão, banca, vagas, taxa de inscrição e principais datas de editais ou seleções',
                'fields' => [
                    ['name' => 'institution', 'type' => 'string', 'description' => 'Órgão ou instituição promotora', 'required' => true, 'options' => []],
                    ['name' => 'organizing_board', 'type' => 'string', 'description' => 'Banca organizadora ou comissão responsável', 'required' => false, 'options' => []],
                    ['name' => 'notice_number', 'type' => 'string', 'description' => 'Número ou identificador do edital', 'required' => false, 'options' => []],
                    ['name' => 'positions_summary', 'type' => 'string', 'description' => 'Cargos, áreas ou programas ofertados', 'required' => true, 'options' => []],
                    ['name' => 'total_vacancies', 'type' => 'integer', 'description' => 'Número total de vagas imediatas, se informado', 'required' => false, 'options' => []],
                    ['name' => 'registration_fee', 'type' => 'number', 'description' => 'Valor da taxa de inscrição numérico, se houver', 'required' => false, 'options' => []],
                    ['name' => 'registration_deadline', 'type' => 'date', 'description' => 'Data limite para inscrição', 'required' => false, 'options' => []],
                    ['name' => 'exam_date', 'type' => 'date', 'description' => 'Data prevista da prova ou etapa principal', 'required' => false, 'options' => []],
                ],
            ],
            [
                'name' => 'Ficha técnica',
                'slug' => 'datasheet',
                'description' => 'Extrai modelo, fabricante, categoria, especificações e garantia de datasheets e manuais',
                'fields' => [
                    ['name' => 'product_name', 'type' => 'string', 'description' => 'Nome comercial do produto', 'required' => true, 'options' => []],
                    ['name' => 'manufacturer', 'type' => 'string', 'description' => 'Fabricante ou marca', 'required' => true, 'options' => []],
                    ['name' => 'model_code', 'type' => 'string', 'description' => 'Código do modelo, SKU ou part number', 'required' => false, 'options' => []],
                    ['name' => 'category', 'type' => 'string', 'description' => 'Categoria do produto ou equipamento', 'required' => true, 'options' => []],
                    ['name' => 'power_or_voltage', 'type' => 'string', 'description' => 'Tensão, potência ou requisitos elétricos, se aplicável', 'required' => false, 'options' => []],
                    ['name' => 'warranty', 'type' => 'string', 'description' => 'Prazo ou condições de garantia', 'required' => false, 'options' => []],
                    ['name' => 'main_specs', 'type' => 'string', 'description' => 'Resumo das especificações técnicas principais', 'required' => true, 'options' => []],
                ],
            ],
            [
                'name' => 'Certificação',
                'slug' => 'certification',
                'description' => 'Extrai instituição, titular, curso ou evento, carga horária, data e código de validação',
                'fields' => [
                    ['name' => 'institution_name', 'type' => 'string', 'description' => 'Instituição ou plataforma emissora', 'required' => true, 'options' => []],
                    ['name' => 'holder_name', 'type' => 'string', 'description' => 'Nome completo do titular do certificado ou diploma', 'required' => true, 'options' => []],
                    ['name' => 'course_or_event', 'type' => 'string', 'description' => 'Nome do curso, formação ou evento', 'required' => true, 'options' => []],
                    ['name' => 'workload_hours', 'type' => 'integer', 'description' => 'Carga horária total em horas', 'required' => false, 'options' => []],
                    ['name' => 'issue_date', 'type' => 'date', 'description' => 'Data de emissão ou conclusão', 'required' => false, 'options' => []],
                    ['name' => 'validation_code', 'type' => 'string', 'description' => 'Código de autenticidade, registro ou URL de validação', 'required' => false, 'options' => []],
                ],
            ],
            [
                'name' => 'Detecção automática',
                'slug' => 'auto-detect',
                'description' => 'Classifica qualquer PDF fora dos modelos padrão e extrai entidades, datas, pontos-chave e resumo',
                'fields' => [
                    ['name' => 'document_type', 'type' => 'string', 'description' => 'Tipo de documento identificado pela IA (ex.: relatório, carta, manual, comprovante)', 'required' => true, 'options' => []],
                    ['name' => 'title', 'type' => 'string', 'description' => 'Título ou assunto principal do arquivo', 'required' => true, 'options' => []],
                    ['name' => 'main_entities', 'type' => 'string', 'description' => 'Principais pessoas, empresas ou instituições mencionadas', 'required' => false, 'options' => []],
                    ['name' => 'key_dates', 'type' => 'string', 'description' => 'Datas ou prazos relevantes encontrados no texto', 'required' => false, 'options' => []],
                    ['name' => 'key_points', 'type' => 'string', 'description' => 'Principais informações e destaques do documento', 'required' => true, 'options' => []],
                    ['name' => 'summary', 'type' => 'string', 'description' => 'Resumo executivo do conteúdo em 2-4 frases', 'required' => true, 'options' => []],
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
