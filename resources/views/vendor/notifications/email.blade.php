{{--
    Modelo de todos os e-mails de notificação (MailMessage). Além do padrão do Laravel:
    - level "success" ou "error" pinta a faixa do cartão e mostra a etiqueta "Tudo certo"/"Atenção";
    - $details (viewData) vira a caixa "campo · valor" logo antes do botão;
    - $preheader (viewData) é o texto que aparece ao lado do assunto na caixa de entrada.
    Os componentes têm versão HTML e texto (resources/views/vendor/mail/{html,text}).
--}}
<x-mail::message :level="$level" :preheader="$preheader ?? ($introLines[0] ?? null)" :brand="$brand ?? null">
<x-mail::tone :level="$level" />

{{-- Greeting --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
# @lang('Hello!')
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Detalhes --}}
@if (! empty($details))
<x-mail::details :items="$details" />

@endif
{{-- Action Button --}}
@isset($actionText)
<x-mail::button :url="$actionUrl" :color="$level === 'success' ? 'success' : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
<x-mail::signature>
@if (! empty($salutation))
{{ $salutation }}
@else
Abraço,<br>Equipe {{ config('app.name') }}
@endif
</x-mail::signature>

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
Se o botão "{{ $actionText }}" não funcionar, copie e cole este endereço no navegador: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
