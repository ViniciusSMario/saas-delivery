<x-layouts.site title="E-mail confirmado" heading="E-mail confirmado!" mascot>
    <div class="papel-saida recado">
        <div class="papel ficha">
            <p>O cardápio online de <strong>{{ $tenant->name }}</strong> já está no ar.</p>
            <dl>
                <div><dt>SEU CARDÁPIO ONLINE</dt><dd><a href="{{ $menuUrl }}" target="_blank" class="btn-link">{{ $menuUrl }}</a></dd></div>
            </dl>
            <a href="{{ $loginUrl }}" class="btn-primary">Entrar no painel</a>
        </div>
    </div>
</x-layouts.site>
