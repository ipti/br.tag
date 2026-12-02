import $ from 'jquery';
import { describe, expect, it } from 'vitest';
import maskSource from '../../themes/default/js/jquery/jquery.mask.min.js?raw';

// Este arquivo NÃO usa `loadPlugins()` de propósito: precisa avaliar o jquery.mask DEPOIS de o campo existir, como o
// `fullmenu.php` faz (o plugin é o último `<script>` do `<body>`, depois do HTML renderizado pelo servidor).

describe('o atributo data-mask é do próprio jquery.mask (por isso os componentes usam data-tag-mask)', () => {
    it('um <input data-mask="cpf"> presente quando o plugin carrega é mascarado pelo plugin, com o texto "cpf" como máscara', async () => {
        const input = document.createElement('input');
        input.setAttribute('data-mask', 'cpf');
        input.value = '52998224725';
        document.body.appendChild(input);

        window.eval(maskSource);
        // O plugin aplica as máscaras de atributo logo no carregamento (e de novo, por observação do DOM, em seguida).
        await new Promise((resolve) => setTimeout(resolve, 50));

        // O plugin tomou o campo para si: já há instância do jquery.mask, aplicada com a máscara literal "cpf".
        expect($.data(input, 'mask')).toBeDefined();
        // Prova do problema: o valor não ficou formatado como CPF (um preset de componentes nunca teria chance).
        expect(input.value).not.toBe('529.982.247-25');
    });

    it('o atributo data-tag-mask não é tocado pelo plugin no carregamento', async () => {
        document.body.innerHTML = '';
        const input = document.createElement('input');
        input.setAttribute('data-tag-mask', 'cpf');
        input.value = '52998224725';
        document.body.appendChild(input);

        await new Promise((resolve) => setTimeout(resolve, 50));

        expect($.data(input, 'mask')).toBeUndefined();
        expect(input.value).toBe('52998224725');
    });
});
