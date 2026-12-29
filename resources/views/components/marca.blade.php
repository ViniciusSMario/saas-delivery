@props(['negativo' => false])
{{-- Logo do sistema. Em cores, só sobre branco ou quase branco; "negativo" (letras brancas) sobre tomate ou preto. Regras: DESIGN.md, seção 3. --}}
<img src="/marca/commy{{ $negativo ? '-negativo' : '' }}.svg" width="500" height="164" alt="{{ config('app.name') }}" {{ $attributes }}>
