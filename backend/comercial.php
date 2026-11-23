<?php
declare(strict_types=1);

require_once __DIR__ . '/operacao.php';

const OFERTAS = [
    'inicial' => ['nome' => 'Inicial', 'limite' => 1, 'perfil' => 'Para quem atende por conta própria.'],
    'equipe' => ['nome' => 'Equipe', 'limite' => 3, 'perfil' => 'Para barbearias com uma equipe pequena.'],
    'equipe_plus' => ['nome' => 'Equipe Plus', 'limite' => 5, 'perfil' => 'Para organizar uma equipe maior.'],
    'personalizado' => ['nome' => 'Personalizado', 'limite' => null, 'perfil' => 'Para operações com mais de cinco profissionais.'],
];

function ofertas(): array
{
    $ofertas = OFERTAS;
    foreach ($ofertas as &$oferta) {
        $oferta['precos'] = $oferta['limite'] === null ? [] : linhas(
            'SELECT p.preco,p.periodicidade FROM planos p WHERE p.nome=? AND p.limite_profissionais=? AND p.ativo=1
            AND p.id=(SELECT MAX(v.id) FROM planos v WHERE v.nome=p.nome AND v.limite_profissionais=p.limite_profissionais
            AND v.periodicidade=p.periodicidade)
            ORDER BY FIELD(p.periodicidade,"MENSAL","TRIMESTRAL","ANUAL")',
            [$oferta['nome'], $oferta['limite']]
        );
    }
    unset($oferta);
    return $ofertas;
}

function whatsapp_comercial(): ?string
{
    $numero = getenv('BARBERFLOW_WHATSAPP');
    if ($numero === false) {
        $numero = '5518996689939';
    }
    return preg_match('/^[1-9][0-9]{9,14}$/D', $numero) ? $numero : null;
}

function ciclo_plano(string $ciclo): string
{
    return match ($ciclo) {
        'MENSAL' => 'mês',
        'TRIMESTRAL' => 'trimestre',
        'ANUAL' => 'ano',
        default => '',
    };
}
