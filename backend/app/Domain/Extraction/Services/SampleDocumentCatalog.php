<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

final class SampleDocumentCatalog
{
    public function __construct(
        private readonly SamplePdfGenerator $generator = new SamplePdfGenerator,
    ) {}

    /**
     * @return array<int, array{slug: string, title: string, filename: string, template_slug: string, description: string}>
     */
    public function list(): array
    {
        return array_map(
            static fn (array $sample): array => [
                'slug' => $sample['slug'],
                'title' => $sample['title'],
                'filename' => $sample['filename'],
                'template_slug' => $sample['template_slug'],
                'description' => $sample['description'],
            ],
            array_values($this->definitions()),
        );
    }

    /**
     * @return array{slug: string, title: string, filename: string, template_slug: string, description: string, content: string}|null
     */
    public function build(string $slug): ?array
    {
        $definition = $this->definitions()[$slug] ?? null;

        if ($definition === null) {
            return null;
        }

        return [
            'slug' => $definition['slug'],
            'title' => $definition['title'],
            'filename' => $definition['filename'],
            'template_slug' => $definition['template_slug'],
            'description' => $definition['description'],
            'content' => $this->generator->generate($definition['pdf_title'], $definition['lines']),
        ];
    }

    /**
     * @return array<string, array{
     *     slug: string,
     *     title: string,
     *     filename: string,
     *     template_slug: string,
     *     description: string,
     *     pdf_title: string,
     *     lines: array<int, string>
     * }>
     */
    private function definitions(): array
    {
        return [
            'invoice-sample' => [
                'slug' => 'invoice-sample',
                'title' => 'Fatura de Serviços Cloud (Exemplo)',
                'filename' => 'amostra_fatura_cloud_2026.pdf',
                'template_slug' => 'invoice',
                'description' => 'Nota fiscal com CNPJ/CPF válidos, impostos, desconto e 3 itens cuja soma fecha exatamente com o subtotal',
                'pdf_title' => 'NOTA FISCAL DE SERVICOS ELETRONICA - NFS-e #2026-0842',
                'lines' => [
                    'Numero da Fatura: NF-2026-0842',
                    'Chave de Acesso: 42261211222333000181550010000008421000008429',
                    'Data de Emissao: 2026-12-05 | Data de Vencimento: 2026-12-20',
                    '',
                    'EMISSOR: Nebulosa Cloud Infraestrutura Ltda',
                    'CNPJ do Emissor: 11.222.333/0001-81',
                    'TOMADOR: Studio Aurora Tecnologia S.A.',
                    'CPF/CNPJ do Tomador: 529.982.247-25',
                    '',
                    'ITENS FATURADOS (Moeda: BRL):',
                    '1. Cluster Kubernetes Gerenciado (3 nos) | Qtd: 1 | Unit: 1850.00 | Subtotal: 1850.00',
                    '2. Banco de Dados PostgreSQL 16 HA | Qtd: 1 | Unit: 920.00 | Subtotal: 920.00',
                    '3. Armazenamento de Objetos S3 (2 TB) | Qtd: 2 | Unit: 140.00 | Subtotal: 280.00',
                    '',
                    'RESUMO FINANCEIRO:',
                    'Subtotal dos Itens: R$ 3050.00',
                    'Tributos Destacados (ISS 5%): R$ 152.50',
                    'Desconto Comercial: R$ 150.00',
                    'Valor Liquido Total a Pagar: R$ 2900.00',
                    'Forma de Pagamento: PIX (chave financeiro@nebulosacloud.com.br)',
                ],
            ],
            'contract-sample' => [
                'slug' => 'contract-sample',
                'title' => 'Contrato de Desenvolvimento de Software (Exemplo)',
                'filename' => 'amostra_contrato_software_2026.pdf',
                'template_slug' => 'contract',
                'description' => 'Contrato de prestação de serviços com partes, CNPJs válidos, vigência, reajuste IPCA e cláusula de rescisão',
                'pdf_title' => 'CONTRATO DE PRESTACAO DE SERVICOS DE ENGENHARIA DE SOFTWARE',
                'lines' => [
                    'Contrato No: CT-2026-119 | Categoria: Prestacao de Servicos (service)',
                    'Objeto: Desenvolvimento, implantacao e sustentacao da plataforma web de automacao documental',
                    '',
                    'CONTRATANTE: Meridiano Logistica Integrada Ltda - CNPJ: 11.222.333/0001-81',
                    'CONTRATADA: Atelier Codigo & Dados Consultoria ME - CNPJ: 33.014.556/0001-96',
                    '',
                    'VIGENCIA E VALORES:',
                    'Inicio da Vigencia: 2026-01-10 | Termino da Vigencia: 2026-12-31',
                    'Renovacao Automatica: Sim, por periodos sucessivos de 12 meses salvo aviso previo',
                    'Valor Mensal Acordado: R$ 14500.00 (cobranca monthly)',
                    'Indice de Reajuste Anual: IPCA',
                    'Multa por Atraso ou Rescisao Imotivada: 10% sobre o saldo remanescente',
                    '',
                    'PRINCIPAIS OBRIGACOES:',
                    '- Entregar releases quinzenais com cobertura minima de testes automatizados',
                    '- Manter sigilo absoluto sobre dados e documentos processados pela plataforma',
                    '- Garantir SLA de atendimento critico em ate 4 horas uteis',
                    '',
                    'RESCISAO E FORO: Rescisao sem onus mediante aviso previo de 30 dias. Foro da Comarca de Criciuma/SC',
                ],
            ],
            'resume-sample' => [
                'slug' => 'resume-sample',
                'title' => 'Currículo Full-Stack Developer (Exemplo)',
                'filename' => 'amostra_curriculo_fullstack_2026.pdf',
                'template_slug' => 'resume',
                'description' => 'Currículo estruturado com contatos, stack, idiomas, histórico de experiências e formação acadêmica',
                'pdf_title' => 'MARINA COSTA OLIVEIRA - ENGENHEIRA DE SOFTWARE FULL-STACK',
                'lines' => [
                    'Email: marina.oliveira@example.com | Telefone: (48) 99812-3456',
                    'Localizacao: Florianopolis, SC - Brasil',
                    'Portfolio: https://github.com/marina-oliveira-dev',
                    'Cargo Objetivo: Full-Stack Software Engineer | Senioridade: mid | Experiencia: 4 anos',
                    '',
                    'RESUMO PROFISSIONAL:',
                    'Desenvolvedora full-stack especializada em Laravel, React, TypeScript e arquiteturas assincronas com Redis e PostgreSQL',
                    '',
                    'COMPETENCIAS TECNICAS: PHP 8.3, Laravel 13, TypeScript, React, PostgreSQL, Redis, Docker, GitHub Actions',
                    'IDIOMAS: Portugues (Nativo), Ingles (Avancado C1), Espanhol (Intermediario)',
                    'CERTIFICACOES: AWS Certified Cloud Practitioner, PostgreSQL Performance Tuning',
                    '',
                    'EXPERIENCIA PROFISSIONAL:',
                    '- Atlas Fintech | Full-Stack Developer | 2024-2026 | Construcao de pipelines assincronos de conciliacao e APIs REST',
                    '- Solis Sistemas | Backend PHP Developer | 2022-2024 | Manutencao de modulos fiscais e migracao para filas Redis',
                    '',
                    'FORMACAO ACADEMICA:',
                    '- Universidade Federal de Santa Catarina (UFSC) | Bacharelado em Ciencia da Computacao | Conclusao: 2024',
                ],
            ],
        ];
    }
}
