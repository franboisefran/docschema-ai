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
                'name' => 'Fatura / Nota Fiscal',
                'slug' => 'invoice',
                'description' => 'Extrai identificação fiscal, emissor, tomador, valores, tributos e tabela detalhada de itens de faturas ou notas fiscais',
                'confidence_threshold' => 0.78,
                'validation_rules' => [
                    ['type' => 'date_gte', 'field' => 'due_date', 'after_or_equal' => 'issue_date'],
                    ['type' => 'number_lte', 'field' => 'discount_amount', 'max_field' => 'total_amount'],
                    ['type' => 'table_sum_matches', 'table' => 'line_items', 'column' => 'subtotal', 'target' => 'subtotal_amount', 'tolerance' => 0.05],
                ],
                'fields' => [
                    $this->field('invoice_number', 'string', 'Número da fatura ou nota fiscal', true, 'Identificação'),
                    $this->field('access_key', 'string', 'Chave de acesso de 44 dígitos (NF-e/NFS-e), se presente', false, 'Identificação'),
                    $this->field('issue_date', 'date', 'Data de emissão do documento', true, 'Identificação'),
                    $this->field('due_date', 'date', 'Data de vencimento do pagamento', false, 'Identificação'),
                    $this->field('issuer_name', 'string', 'Razão social ou nome do emissor', true, 'Emissor'),
                    $this->field('issuer_document', 'cpf_cnpj', 'CNPJ ou CPF do emissor', false, 'Emissor'), $this->field('customer_name', 'string', 'Nome ou razão social do cliente/tomador', false, 'Tomador'),
                    $this->field('customer_document', 'cpf_cnpj', 'CPF ou CNPJ do cliente/tomador', false, 'Tomador'),
                    $this->field('currency', 'enum', 'Moeda do documento', true, 'Financeiro', ['BRL', 'USD', 'EUR', 'OTHER']), $this->field('subtotal_amount', 'currency', 'Soma bruta dos itens antes de descontos ou acréscimos', false, 'Financeiro'),
                    $this->field('tax_amount', 'currency', 'Valor total de tributos/impostos destacados', false, 'Financeiro'),
                    $this->field('discount_amount', 'currency', 'Valor total de descontos aplicados', false, 'Financeiro'), $this->field('total_amount', 'currency', 'Valor líquido total a pagar', true, 'Financeiro'),
                    $this->field('payment_method', 'enum', 'Forma de pagamento indicada', false, 'Financeiro', ['pix', 'boleto', 'credit_card', 'bank_transfer', 'cash', 'other']), $this->field('line_items', 'table', 'Itens, produtos ou serviços cobrados na fatura', false, 'Itens', [], [
                        $this->column('description', 'string', 'Descrição do produto ou serviço', true),
                        $this->column('quantity', 'number', 'Quantidade faturada', false), $this->column('unit_price', 'currency', 'Valor unitário', false),
                        $this->column('subtotal', 'currency', 'Valor total da linha', true),
                    ]),
                ],
            ],
            [
                'name' => 'Currículo',
                'slug' => 'resume',
                'description' => 'Estrutura dados de contato, senioridade, stack técnica, histórico profissional e formação acadêmica',
                'confidence_threshold' => 0.75,
                'validation_rules' => [],
                'fields' => [
                    $this->field('candidate_name', 'string', 'Nome completo do candidato', true, 'Contato'), $this->field('email', 'email', 'Endereço de e-mail principal', false, 'Contato'),
                    $this->field('phone', 'phone', 'Telefone ou WhatsApp de contato', false, 'Contato'), $this->field('location', 'string', 'Cidade, estado ou país de residência', false, 'Contato'),
                    $this->field('portfolio_url', 'url', 'URL principal do LinkedIn, GitHub ou portfólio', false, 'Contato'),
                    $this->field('target_role', 'string', 'Cargo atual ou objetivo profissional', false, 'Perfil'), $this->field('seniority_level', 'enum', 'Nível estimado de senioridade', true, 'Perfil', ['intern', 'junior', 'mid', 'senior', 'lead', 'staff']),
                    $this->field('years_of_experience', 'integer', 'Anos totais de experiência profissional estimados', false, 'Perfil'),
                    $this->field('summary', 'string', 'Resumo objetivo do perfil em 2-3 frases', true, 'Perfil'), $this->field('skills', 'string_list', 'Lista de tecnologias, ferramentas e competências citadas', true, 'Competências'),
                    $this->field('languages', 'string_list', 'Idiomas e níveis de proficiência informados', false, 'Competências'),
                    $this->field('certifications', 'string_list', 'Certificações ou cursos relevantes', false, 'Competências'),
                    $this->field('experiences', 'table', 'Histórico de experiências profissionais', false, 'Experiência', [], [
                        $this->column('company', 'string', 'Nome da empresa ou organização', true),
                        $this->column('role', 'string', 'Cargo ocupado', true), $this->column('period', 'string', 'Período informado (ex.: 2023-2026)', false),
                        $this->column('highlights', 'string', 'Principais entregas ou responsabilidades', false),
                    ]),
                    $this->field('education', 'table', 'Formação acadêmica', false, 'Formação', [], [
                        $this->column('institution', 'string', 'Instituição de ensino', true),
                        $this->column('degree', 'string', 'Curso e grau acadêmico', true),
                        $this->column('completion_year', 'integer', 'Ano de conclusão ou previsão', false),
                    ]),
                ],
            ],
            [
                'name' => 'Notificação / Ofício',
                'slug' => 'official-notice',
                'description' => 'Extrai órgão emissor, destinatário, protocolo, fundamentação legal, prazos e providências exigidas',
                'confidence_threshold' => 0.78,
                'validation_rules' => [
                    ['type' => 'date_gte', 'field' => 'deadline_date', 'after_or_equal' => 'issue_date'],
                ],
                'fields' => [
                    $this->field('document_title', 'string', 'Título ou assunto principal do documento', true, 'Identificação'),
                    $this->field('notice_category', 'enum', 'Natureza da comunicação', false, 'Identificação', ['official_letter', 'subpoena', 'fine', 'compliance_notice', 'administrative', 'other']),
                    $this->field('reference_number', 'string', 'Número de protocolo, processo ou ofício', false, 'Identificação'),
                    $this->field('issue_date', 'date', 'Data de emissão do documento', true, 'Identificação'),
                    $this->field('issuer_or_authority', 'string', 'Órgão, empresa ou autoridade emissora', true, 'Partes'),
                    $this->field('issuer_contact_email', 'email', 'E-mail de contato ou protocolo do emissor, se informado', false, 'Partes'), $this->field('recipient_name', 'string', 'Nome ou razão social do destinatário/notificado', false, 'Partes'),
                    $this->field('recipient_document', 'cpf_cnpj', 'CPF ou CNPJ do destinatário, se informado', false, 'Partes'),
                    $this->field('deadline_date', 'date', 'Data limite para resposta, defesa ou cumprimento', false, 'Prazos & Ações'),
                    $this->field('fine_or_amount', 'currency', 'Valor de multa, cobrança ou penalidade mencionada', false, 'Prazos & Ações'),
                    $this->field('legal_basis', 'string_list', 'Artigos, leis, decretos ou cláusulas citadas como base', false, 'Prazos & Ações'),
                    $this->field('required_actions', 'string_list', 'Lista de ações ou documentos exigidos do destinatário', false, 'Prazos & Ações'),
                    $this->field('summary', 'string', 'Resumo objetivo do conteúdo em 2-3 frases', true, 'Prazos & Ações'),
                ],
            ],
            [
                'name' => 'Artigo científico',
                'slug' => 'scientific-article',
                'description' => 'Extrai metadados bibliográficos, autores, metodologia, amostra, resultados e limitações de artigos acadêmicos',
                'confidence_threshold' => 0.75,
                'validation_rules' => [],
                'fields' => [
                    $this->field('title', 'string', 'Título completo do artigo', true, 'Metadados'),
                    $this->field('authors', 'string_list', 'Lista com o nome de cada autor', true, 'Metadados'),
                    $this->field('institutions', 'string_list', 'Universidades ou centros de pesquisa afiliados', false, 'Metadados'), $this->field('journal_or_venue', 'string', 'Periódico, conferência ou repositório de publicação', false, 'Metadados'),
                    $this->field('publication_year', 'integer', 'Ano de publicação', false, 'Metadados'),
                    $this->field('doi_or_url', 'url', 'Link DOI ou URL oficial do artigo', false, 'Metadados'), $this->field('research_area', 'string', 'Área de conhecimento ou disciplina principal', true, 'Pesquisa'),
                    $this->field('study_type', 'enum', 'Tipo de estudo predominante', false, 'Pesquisa', ['empirical', 'experimental', 'systematic_review', 'case_study', 'theoretical', 'survey', 'other']), $this->field('methodology', 'string', 'Descrição concisa da metodologia e instrumentos utilizados', false, 'Pesquisa'),
                    $this->field('sample_size', 'integer', 'Tamanho da amostra ou volume principal analisado, se numérico', false, 'Pesquisa'),
                    $this->field('keywords', 'string_list', 'Palavras-chave do artigo', false, 'Resultados'), $this->field('key_findings', 'string', 'Principais resultados e conclusões em 2-4 frases', true, 'Resultados'),
                    $this->field('limitations', 'string_list', 'Limitações ou trabalhos futuros apontados pelos autores', false, 'Resultados'),
                ],
            ],
            [
                'name' => 'Contrato',
                'slug' => 'contract',
                'description' => 'Identifica partes, documentos fiscais, vigência, valores, reajuste, obrigações, rescisão e foro',
                'confidence_threshold' => 0.80,
                'validation_rules' => [
                    ['type' => 'date_gte', 'field' => 'end_date', 'after_or_equal' => 'start_date'],
                ],
                'fields' => [
                    $this->field('contract_number', 'string', 'Número ou código identificador do contrato', false, 'Identificação'),
                    $this->field('contract_type', 'enum', 'Categoria do contrato', false, 'Identificação', ['service', 'lease', 'employment', 'nda', 'supply', 'partnership', 'other']),
                    $this->field('contract_object', 'string', 'Objeto principal do contrato em 1-2 frases', true, 'Identificação'),
                    $this->field('contractor_name', 'string', 'Nome ou razão social da parte contratante', true, 'Partes'),
                    $this->field('contractor_document', 'cpf_cnpj', 'CPF ou CNPJ da parte contratante', false, 'Partes'), $this->field('contracted_name', 'string', 'Nome ou razão social da parte contratada', true, 'Partes'),
                    $this->field('contracted_document', 'cpf_cnpj', 'CPF ou CNPJ da parte contratada', false, 'Partes'), $this->field('start_date', 'date', 'Data de início da vigência', false, 'Vigência'),
                    $this->field('end_date', 'date', 'Data de término da vigência, se determinada', false, 'Vigência'),
                    $this->field('auto_renewal', 'boolean', 'Indica se há renovação automática prevista', false, 'Vigência'),
                    $this->field('contract_value', 'currency', 'Valor total ou mensal acordado', false, 'Financeiro'), $this->field('billing_cycle', 'enum', 'Periodicidade de cobrança', false, 'Financeiro', ['one_time', 'monthly', 'quarterly', 'annual', 'milestone', 'other']),
                    $this->field('adjustment_index', 'enum', 'Índice de reajuste previsto', false, 'Financeiro', ['IPCA', 'IGP-M', 'INPC', 'NONE', 'OTHER']),
                    $this->field('penalty_percentage', 'percentage', 'Percentual de multa por atraso ou rescisão, se especificado', false, 'Cláusulas'),
                    $this->field('key_obligations', 'string_list', 'Principais obrigações ou entregáveis contratuais', false, 'Cláusulas'),
                    $this->field('termination_summary', 'string', 'Resumo das condições de rescisão, aviso prévio e foro', false, 'Cláusulas'),
                ],
            ],
            [
                'name' => 'Edital',
                'slug' => 'public-notice',
                'description' => 'Estrutura órgão, banca, quadro de cargos/vagas, requisitos, taxa de inscrição e cronograma completo',
                'confidence_threshold' => 0.78,
                'validation_rules' => [
                    ['type' => 'date_gte', 'field' => 'exam_date', 'after_or_equal' => 'registration_deadline'],
                ],
                'fields' => [
                    $this->field('institution', 'string', 'Órgão ou instituição promotora', true, 'Identificação'),
                    $this->field('organizing_board', 'string', 'Banca organizadora ou comissão responsável', false, 'Identificação'),
                    $this->field('notice_number', 'string', 'Número ou identificador do edital', false, 'Identificação'),
                    $this->field('publication_date', 'date', 'Data de publicação do edital', false, 'Identificação'),
                    $this->field('official_portal_url', 'url', 'URL oficial de inscrição ou acompanhamento', false, 'Identificação'),
                    $this->field('positions_summary', 'string', 'Resumo dos cargos, cursos ou linhas ofertadas', true, 'Vagas & Taxas'), $this->field('total_vacancies', 'integer', 'Número total de vagas imediatas ofertadas', false, 'Vagas & Taxas'),
                    $this->field('registration_fee', 'currency', 'Valor principal da taxa de inscrição', false, 'Vagas & Taxas'),
                    $this->field('registration_deadline', 'date', 'Data limite para inscrição', false, 'Cronograma'),
                    $this->field('exam_date', 'date', 'Data prevista da prova ou avaliação principal', false, 'Cronograma'),
                    $this->field('requirements', 'string_list', 'Requisitos principais de escolaridade ou elegibilidade', false, 'Requisitos'), $this->field('selection_stages', 'string_list', 'Etapas do processo seletivo (ex.: prova objetiva, títulos)', false, 'Requisitos'),
                    $this->field('positions', 'table', 'Quadro detalhado de cargos/vagas ofertadas', false, 'Tabelas', [], [$this->column('role', 'string', 'Cargo, área ou curso', true),
                        $this->column('vacancies', 'integer', 'Quantidade de vagas', false), $this->column('salary', 'currency', 'Remuneração ou bolsa, se informada', false),
                    ]),
                    $this->field('schedule', 'table', 'Cronograma de datas importantes do edital', false, 'Tabelas', [], [$this->column('stage', 'string', 'Descrição do evento ou etapa', true),
                        $this->column('start_date', 'date', 'Data de início ou data única', false),
                        $this->column('end_date', 'date', 'Data final, quando houver período', false),
                    ]),
                ],
            ],
            [
                'name' => 'Ficha técnica',
                'slug' => 'datasheet',
                'description' => 'Extrai fabricante, modelo, características elétricas/físicas, certificações e tabela de especificações',
                'confidence_threshold' => 0.75,
                'validation_rules' => [],
                'fields' => [
                    $this->field('product_name', 'string', 'Nome comercial do produto ou equipamento', true, 'Produto'),
                    $this->field('manufacturer', 'string', 'Fabricante ou marca', true, 'Produto'), $this->field('model_code', 'string', 'Código do modelo, SKU ou part number', false, 'Produto'),
                    $this->field('category', 'string', 'Categoria técnica do equipamento', true, 'Produto'),
                    $this->field('document_revision', 'string', 'Versão ou revisão do datasheet/manual', false, 'Produto'),
                    $this->field('power_or_voltage', 'string', 'Tensão, corrente, potência ou requisitos de alimentação', false, 'Elétrica & Dimensões'),
                    $this->field('dimensions_and_weight', 'string', 'Dimensões físicas e peso do equipamento', false, 'Elétrica & Dimensões'),
                    $this->field('operating_conditions', 'string', 'Faixa de temperatura, umidade ou grau de proteção (IP)', false, 'Elétrica & Dimensões'),
                    $this->field('warranty', 'string', 'Prazo ou condições de garantia', false, 'Conformidade'),
                    $this->field('certifications', 'string_list', 'Normas e certificações atendidas (ex.: INMETRO, CE, ISO)', false, 'Conformidade'),
                    $this->field('included_accessories', 'string_list', 'Itens ou acessórios inclusos na embalagem', false, 'Conformidade'),
                    $this->field('main_specs', 'string', 'Resumo das especificações técnicas de destaque', true, 'Especificações'),
                    $this->field('technical_specs', 'table', 'Tabela de parâmetros técnicos do datasheet', false, 'Especificações', [], [
                        $this->column('parameter', 'string', 'Nome do parâmetro técnico', true),
                        $this->column('value', 'string', 'Valor especificado', true), $this->column('unit', 'string', 'Unidade de medida, se houver', false),
                    ]),
                ],
            ],
            [
                'name' => 'Certificação / Diploma',
                'slug' => 'certification',
                'description' => 'Extrai instituição, titular, documento, curso, carga horária, vigência, conteúdo programático e validação',
                'confidence_threshold' => 0.78,
                'validation_rules' => [
                    ['type' => 'date_gte', 'field' => 'expiration_date', 'after_or_equal' => 'issue_date'],
                ],
                'fields' => [
                    $this->field('institution_name', 'string', 'Instituição ou plataforma emissora', true, 'Instituição'),
                    $this->field('institution_cnpj', 'cpf_cnpj', 'CNPJ da instituição emissora, se presente', false, 'Instituição'),
                    $this->field('holder_name', 'string', 'Nome completo do titular do certificado ou diploma', true, 'Titular'),
                    $this->field('holder_document', 'cpf_cnpj', 'CPF do titular, se informado', false, 'Titular'), $this->field('course_or_event', 'string', 'Nome do curso, formação, certificação ou evento', true, 'Curso & Carga'),
                    $this->field('credential_type', 'enum', 'Tipo de credencial emitida', false, 'Curso & Carga', ['course', 'degree', 'professional_cert', 'event', 'workshop', 'other']), $this->field('workload_hours', 'integer', 'Carga horária total em horas', false, 'Curso & Carga'),
                    $this->field('issue_date', 'date', 'Data de emissão ou conclusão', false, 'Curso & Carga'),
                    $this->field('expiration_date', 'date', 'Data de validade/expiração, se aplicável', false, 'Curso & Carga'),
                    $this->field('covered_topics', 'string_list', 'Módulos ou conteúdos programáticos listados no verso/corpo', false, 'Curso & Carga'),
                    $this->field('validation_code', 'string', 'Código de autenticidade, registro MEC ou hash', false, 'Autenticidade'),
                    $this->field('validation_url', 'url', 'URL pública para verificação de autenticidade', false, 'Autenticidade'),
                ],
            ],
            [
                'name' => 'Detecção automática',
                'slug' => 'auto-detect',
                'description' => 'Classifica qualquer PDF fora dos modelos padrão e extrai entidades, datas, valores, ações e resumo executivo',
                'confidence_threshold' => 0.70,
                'validation_rules' => [],
                'fields' => [
                    $this->field('document_type', 'string', 'Tipo de documento identificado pela IA (ex.: relatório, carta, manual, ata)', true, 'Classificação'),
                    $this->field('title', 'string', 'Título ou assunto principal do arquivo', true, 'Classificação'),
                    $this->field('language', 'enum', 'Idioma predominante do documento', true, 'Classificação', ['pt', 'en', 'es', 'other']),
                    $this->field('issuer_or_author', 'string', 'Autor, emissor ou organização responsável', false, 'Entidades'),
                    $this->field('main_entities', 'string_list', 'Principais pessoas, empresas, órgãos ou sistemas mencionados', false, 'Entidades'),
                    $this->field('reference_codes', 'string_list', 'Protocolos, números de série, códigos ou identificadores', false, 'Entidades'),
                    $this->field('key_dates', 'string_list', 'Datas ou prazos relevantes encontrados no texto', false, 'Conteúdo'),
                    $this->field('monetary_values', 'string_list', 'Valores financeiros relevantes mencionados com contexto curto', false, 'Conteúdo'),
                    $this->field('key_points', 'string_list', 'Principais fatos e informações de destaque do documento', true, 'Conteúdo'),
                    $this->field('action_items', 'string_list', 'Pendências, próximos passos ou ações sugeridas pelo texto', false, 'Conteúdo'),
                    $this->field('summary', 'string', 'Resumo executivo do conteúdo em 2-4 frases', true, 'Conteúdo'),
                ],
            ],
            [
                'name' => 'Boleto / Comprovante Bancário',
                'slug' => 'bank-slip',
                'description' => 'Extrai linha digitável, beneficiário, pagador, datas, descontos, juros e autenticação de boletos ou comprovantes',
                'confidence_threshold' => 0.80,
                'validation_rules' => [
                    ['type' => 'date_gte', 'field' => 'due_date', 'after_or_equal' => 'issue_date'],
                    ['type' => 'number_lte', 'field' => 'discount_amount', 'max_field' => 'document_amount'],
                ],
                'fields' => [
                    $this->field('document_kind', 'enum', 'Modalidade do documento financeiro', true, 'Identificação', ['boleto', 'pix', 'ted', 'doc', 'card_receipt', 'other']),
                    $this->field('bank_name', 'string', 'Instituição financeira emissora ou recebedora', false, 'Identificação'),
                    $this->field('digitable_line', 'string', 'Linha digitável, código de barras ou chave PIX', false, 'Identificação'),
                    $this->field('authentication_code', 'string', 'Código de autenticação bancária ou ID da transação (E2E)', false, 'Identificação'),
                    $this->field('beneficiary_name', 'string', 'Nome ou razão social do beneficiário/recebedor', true, 'Beneficiário'),
                    $this->field('beneficiary_document', 'cpf_cnpj', 'CPF ou CNPJ do beneficiário', false, 'Beneficiário'),
                    $this->field('payer_name', 'string', 'Nome ou razão social do pagador', false, 'Pagador'),
                    $this->field('payer_document', 'cpf_cnpj', 'CPF ou CNPJ do pagador', false, 'Pagador'), $this->field('issue_date', 'date', 'Data de emissão do documento', false, 'Valores & Datas'),
                    $this->field('due_date', 'date', 'Data de vencimento', false, 'Valores & Datas'), $this->field('payment_date', 'date', 'Data efetiva de pagamento ou agendamento', false, 'Valores & Datas'),
                    $this->field('document_amount', 'currency', 'Valor nominal original do documento', true, 'Valores & Datas'), $this->field('discount_amount', 'currency', 'Desconto ou abatimento aplicado', false, 'Valores & Datas'),
                    $this->field('interest_or_fine', 'currency', 'Juros, multa ou encargos cobrados', false, 'Valores & Datas'), $this->field('amount_paid', 'currency', 'Valor final pago ou cobrado', false, 'Valores & Datas'),
                ],
            ],
            [
                'name' => 'Laudo / Relatório Técnico',
                'slug' => 'technical-report',
                'description' => 'Extrai escopo, responsável técnico, normas de referência, achados classificados por severidade e recomendações',
                'confidence_threshold' => 0.78,
                'validation_rules' => [],
                'fields' => [
                    $this->field('report_title', 'string', 'Título do laudo ou relatório técnico', true, 'Identificação'),
                    $this->field('report_number', 'string', 'Código, ART, RRT ou número do relatório', false, 'Identificação'),
                    $this->field('issue_date', 'date', 'Data de emissão do laudo', true, 'Identificação'),
                    $this->field('client_or_requester', 'string', 'Empresa, órgão ou cliente solicitante', false, 'Identificação'),
                    $this->field('responsible_name', 'string', 'Nome do responsável técnico signatário', false, 'Responsável Técnico'),
                    $this->field('responsible_registration', 'string', 'Registro profissional (CREA, CAU, CRQ, CRM, etc.)', false, 'Responsável Técnico'),
                    $this->field('responsible_email', 'email', 'E-mail de contato do responsável ou laboratório', false, 'Responsável Técnico'),
                    $this->field('scope', 'string', 'Objeto ou escopo da inspeção/avaliação técnica', true, 'Análise'),
                    $this->field('overall_status', 'enum', 'Parecer conclusivo geral', true, 'Análise', ['compliant', 'non_compliant', 'partially_compliant', 'inconclusive']),
                    $this->field('referenced_standards', 'string_list', 'Normas técnicas (ABNT, ISO, NR) utilizadas como critério', false, 'Análise'),
                    $this->field('conclusion', 'string', 'Síntese da conclusão técnica em 2-3 frases', true, 'Análise'),
                    $this->field('findings', 'table', 'Tabela de achados, não conformidades ou medições', false, 'Achados & Recomendações', [], [
                        $this->column('item', 'string', 'Item, ambiente ou componente inspecionado', true),
                        $this->column('severity', 'enum', 'Criticidade do achado', false, ['low', 'medium', 'high', 'critical']), $this->column('description', 'string', 'Descrição objetiva da constatação', true),
                        $this->column('action_required', 'string', 'Ação corretiva sugerida', false),
                    ]),
                    $this->field('recommendations', 'string_list', 'Recomendações prioritárias listadas no parecer', false, 'Achados & Recomendações'),
                ],
            ],
        ];

        foreach ($templates as $definition) {
            $template = ExtractionTemplate::updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'fields' => $definition['fields'],
                    'validation_rules' => $definition['validation_rules'],
                    'confidence_threshold' => $definition['confidence_threshold'],
                ],
            );

            $template->refresh();
            $template->recordVersion('Template padrão sincronizado pelo seeder');
        }
    }

    /**
     * @param  array<int, string>  $options
     * @param  array<int, array<string, mixed>>  $columns
     * @return array<string, mixed>
     */
    private function field(
        string $name,
        string $type,
        string $description,
        bool $required = true,
        ?string $group = null,
        array $options = [],
        array $columns = [],
    ): array {
        return [
            'name' => $name,
            'type' => $type,
            'description' => $description,
            'required' => $required,
            'group' => $group,
            'options' => $options,
            'columns' => $columns,
        ];
    }

    /**
     * @param  array<int, string>  $options
     * @return array<string, mixed>
     */
    private function column(
        string $name,
        string $type,
        string $description,
        bool $required = false,
        array $options = [],
    ): array {
        return [
            'name' => $name,
            'type' => $type,
            'description' => $description,
            'required' => $required,
            'options' => $options,
        ];
    }
}
