const menu = document.querySelector('.menu-toggle');

if (menu) {
    menu.addEventListener('click', () => {
        const aberto = menu.getAttribute('aria-expanded') === 'true';
        menu.setAttribute('aria-expanded', String(!aberto));
        document.body.classList.toggle('menu-aberto', !aberto);
    });
}

document.querySelectorAll('[data-confirmar]').forEach((button) => {
    button.addEventListener('click', (event) => {
        if (!window.confirm(button.dataset.confirmar)) event.preventDefault();
    });
});

document.querySelectorAll('[data-confirmar-reserva]').forEach((button) => {
    button.form.addEventListener('submit', (event) => {
        if (event.submitter !== button) return;
        for (const input of button.form.querySelectorAll('[data-reserva]')) {
            if (input.value.trim()) continue;
            event.preventDefault();
            input.setCustomValidity('Preencha este campo para confirmar a reserva.');
            input.reportValidity();
            input.addEventListener('input', () => input.setCustomValidity(''), { once: true });
            break;
        }
    });
});

document.querySelectorAll('[data-copiar]').forEach((button) => {
    button.addEventListener('click', async () => {
        const campo = document.getElementById(button.dataset.copiar);
        campo.value = new URL(campo.value, location.origin).href;
        campo.select();
        try {
            await navigator.clipboard.writeText(campo.value);
            button.textContent = 'Link copiado';
        } catch {
            button.textContent = 'Link selecionado';
        }
    });
});
