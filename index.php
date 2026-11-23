<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/comercial.php';
require_once __DIR__ . '/views/interface.php';
try {
    require_once __DIR__ . '/backend/conexao.php';
    $ofertas = ofertas();
} catch (mysqli_sql_exception) {
    $ofertas = OFERTAS;
}

cabecalho('Gestão para barbearias', 'publico', 'Organize a agenda, a equipe e os clientes da sua barbearia. Ofereça reservas online com o BarberFlow.');
?>
<header class="nav-publica container">
    <?php marca(); ?>
    <nav aria-label="Navegação principal"><a href="#recursos">Recursos</a><a href="#como-funciona">Como funciona</a><a href="#planos">Planos</a></nav>
    <a class="botao secundario" href="<?= BASE ?>login.php">Entrar no painel</a>
</header>
<main>
    <section class="hero container">
        <div class="hero-texto">
            <p class="etiqueta">Gestão para barbearias</p>
            <h1>A barbearia <em>no seu ritmo.</em></h1>
            <p>Organize a agenda, a equipe e os clientes em um só lugar. E deixe seus clientes reservarem pelo celular, na hora que for melhor para eles.</p>
            <div class="acoes"><a class="botao principal" href="#planos">Conhecer os planos</a><a class="botao secundario" href="#recursos">Explorar os recursos</a></div>
        </div>
        <div class="hero-foto">
            <img src="<?= BASE ?>assets/barbearia-editorial.webp" alt="Barbeiro fazendo um degradê em um cliente" width="1000" height="1250" fetchpriority="high">
            <div class="amostra-reserva"><span class="icone-cartao" aria-hidden="true">▦</span><div><small>Exemplo de reserva</small><strong>Corte e barba</strong><span>14:30 · 45 min</span></div><span class="selo verde">Confirmado</span></div>
        </div>
    </section>

    <section id="recursos" class="secao-recursos">
        <div class="container">
            <div class="cab-secao"><p class="etiqueta">Recursos</p><h2>Da primeira reserva ao último corte.</h2><p>Você acompanha os atendimentos enquanto o portal mostra aos clientes os horários que sua equipe pode oferecer.</p></div>
            <div class="grade-recursos">
                <?php foreach ([
                    ['▦', 'Agenda da barbearia', 'Consulte o dia, marque horários no balcão e acompanhe atendimentos confirmados e concluídos.'],
                    ['✂', 'Equipe e serviços', 'Defina o expediente de cada profissional e configure os serviços, preços e duração.'],
                    ['◎', 'Portal e clientes', 'Compartilhe seu link de reservas. Os contatos ficam no painel e o cliente recebe um link para gerenciar a própria reserva.'],
                ] as [$icone, $titulo, $texto]): ?>
                    <article class="cartao recurso"><span class="icone-cartao" aria-hidden="true"><?= h($icone) ?></span><h3><?= h($titulo) ?></h3><p><?= h($texto) ?></p></article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="container secao como" id="como-funciona">
        <div class="cab-secao"><p class="etiqueta">Como funciona</p><h2>Seu link abre a agenda.</h2><p>Configure a barbearia no painel e compartilhe o portal com seus clientes.</p></div>
        <ol class="passos">
            <li><strong>Configure os atendimentos</strong><p>Cadastre os profissionais, defina o expediente e publique os serviços.</p></li>
            <li><strong>Compartilhe seu portal</strong><p>Envie o link diretamente aos clientes ou inclua na bio da barbearia.</p></li>
            <li><strong>Acompanhe as reservas</strong><p>As novas reservas aparecem na agenda da barbearia e do profissional vinculado.</p></li>
        </ol>
    </section>

    <section id="planos" class="secao-planos">
        <div class="container secao">
            <div class="cab-secao"><p class="etiqueta">Planos</p><h2>O plano acompanha sua equipe.</h2><p>Escolha pelo número de profissionais ativos. Todos incluem agenda, clientes, serviços e portal de reservas.</p></div>
            <div class="grade-planos">
                <?php foreach ($ofertas as $chave => $oferta): ?>
                <article class="cartao oferta <?= $chave === 'equipe' ? 'oferta-destaque' : '' ?>">
                    <div><h3><?= h($oferta['nome']) ?></h3><p><?= h($oferta['perfil']) ?></p></div>
                    <div>
                        <strong class="vagas-plano"><?= $oferta['limite'] ? (int) $oferta['limite'] : '6+' ?></strong><p><?= $oferta['limite'] === 1 ? 'profissional ativo' : 'profissionais ativos' ?></p>
                    </div>
                    <div>
                        <?php foreach ($oferta['precos'] ?? [] as $preco): ?><p><strong><?= reais($preco['preco']) ?></strong> / <?= h(ciclo_plano($preco['periodicidade'])) ?></p><?php endforeach; ?>
                        <?php if (empty($oferta['precos'])): ?><p>Preço sob consulta</p><?php endif; ?>
                    </div>
                    <a class="botao <?= $chave === 'equipe' ? 'principal' : 'secundario' ?>" href="<?= BASE ?>compra.php?plano=<?= h($chave) ?>"><?= $chave === 'personalizado' ? 'Falar com o comercial' : 'Consultar plano' ?></a>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</main>
<footer class="rodape-publico container"><?php marca(); ?><small>© <?= date('Y') ?> BarberFlow</small><a href="<?= BASE ?>login.php">Acessar plataforma</a></footer>
</body></html>
