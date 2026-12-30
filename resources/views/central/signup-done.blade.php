<x-layouts.site title="Conta criada" :heading="'Tudo pronto, '.$tenant->name.'!'" mascot>
    <div class="papel-saida recado">
        <div class="papel ficha">
            <p>
                Seu teste grátis vai até <strong>{{ $tenant->trial_ends_at?->timezone('America/Sao_Paulo')->format('d/m/Y') }}</strong>.
                Enviamos um link de confirmação para <strong>{{ $tenant->billing_email }}</strong>: o cardápio online entra no ar quando você confirmar.
                Já dá para entrar no painel e montar o cardápio.
            </p>
            <dl>
                <div><dt>SEU PAINEL</dt><dd><a href="{{ $loginUrl }}" class="btn-link">{{ $loginUrl }}</a></dd></div>
                <div><dt>SEU CARDÁPIO ONLINE</dt><dd><a href="{{ $menuUrl }}" target="_blank" class="btn-link">{{ $menuUrl }}</a></dd></div>
            </dl>
            <a href="{{ $loginUrl }}" class="btn-primary">Entrar no painel</a>
            <p>Dica: comece cadastrando as categorias e os produtos do cardápio.</p>
        </div>
    </div>
</x-layouts.site>
