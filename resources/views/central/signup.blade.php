@php($port = parse_url(config('app.url'), PHP_URL_PORT))
@php($trial = (int) ($plans->min('trial_days') ?? 14))
<x-layouts.site title="Criar conta" heading="Crie sua conta" :lead="$trial.' dias grátis, sem cartão. Leva um minuto.'">
    <div class="cadastro miolo">
        <div class="papel-saida">
            {{-- Endereço: digitando, o hífen do fim fica (senão não dá para digitar pizzaria-do...); ao sair do campo, sai. --}}
            <form method="POST" action="{{ route('signup.store') }}" class="papel ficha"
              x-data="{
                  name: @js(old('name', '')),
                  slug: @js(old('slug', '')),
                  touched: @js((bool) old('slug')),
                  status: null,
                  timer: null,
                  plan: @js(old('plan', $selected)),
                  suggest() { if (! this.touched) { this.slug = this.slugify(this.name); this.check(); } },
                  slugify(s, typing = false) {
                      const slug = s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+/, '').slice(0, 40);
                      return typing ? slug : slug.replace(/-+$/, '');
                  },
                  check() {
                      clearTimeout(this.timer);
                      if (this.slug.length < 3) { this.status = null; return; }
                      this.status = 'checking';
                      this.timer = setTimeout(async () => {
                          try {
                              const r = await (await fetch(@js(route('signup.check')) + '?slug=' + encodeURIComponent(this.slug))).json();
                              this.status = r.available ? 'ok' : 'taken';
                          } catch (e) { this.status = null; }
                      }, 350);
                  },
              }" x-init="if (slug) check()">
                @csrf
                {{-- Campo escondido contra robôs --}}
                <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off">

                @if ($errors->any())
                    <p class="field-error outline-none" role="alert" tabindex="-1" x-init="$el.focus()">{{ $errors->first('signup') ?: 'Confira os campos marcados abaixo. A senha precisa ser digitada de novo.' }}</p>
                @endif

                <fieldset>
                    <legend>Estabelecimento</legend>
                    <div class="campos">
                        <div>
                            <label for="name" class="label">Nome do estabelecimento</label>
                            <input id="name" name="name" type="text" class="input" x-model="name" @input="suggest()" required maxlength="120" placeholder="Ex.: Pizzaria do João">
                            @error('name') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="slug" class="label">Endereço do seu sistema e do cardápio</label>
                            <div class="endereco">
                                <span>{{ parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https' }}://</span>
                                <input id="slug" name="slug" type="text" x-model="slug"
                                       @input="touched = true; slug = slugify(slug, true); check()" @blur="slug = slugify(slug); check()" required maxlength="40" placeholder="pizzaria-do-joao" autocomplete="off">
                                <span>.{{ $baseDomain }}{{ $port ? ':'.$port : '' }}</span>
                            </div>
                            <div aria-live="polite">
                                <p class="hint" x-show="status === 'checking'">Verificando...</p>
                                <p class="vale" x-show="status === 'ok'" x-cloak>✓ Disponível</p>
                                <p class="field-error" x-show="status === 'taken'" x-cloak>Este endereço já está em uso. Tente outro.</p>
                            </div>
                            @error('slug') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Seus dados de acesso</legend>
                    <div class="campos campos-dois">
                        <div>
                            <label for="owner_name" class="label">Seu nome</label>
                            <input id="owner_name" name="owner_name" type="text" class="input" value="{{ old('owner_name') }}" required autocomplete="name">
                            @error('owner_name') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="phone" class="label">WhatsApp (opcional)</label>
                            <input id="phone" name="phone" type="tel" data-mask="phone" class="input" value="{{ old('phone') }}" autocomplete="tel" placeholder="(11) 98888-7777">
                        </div>
                        <div class="campo-largo">
                            <label for="email" class="label">E-mail</label>
                            <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autocomplete="email">
                            @error('email') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="password" class="label">Senha</label>
                            <input id="password" name="password" type="password" class="input" required minlength="8" autocomplete="new-password">
                            @error('password') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="password_confirmation" class="label">Confirme a senha</label>
                            {{-- Conferido antes de enviar: se voltasse com erro, as duas senhas viriam vazias. --}}
                            <input id="password_confirmation" name="password_confirmation" type="password" class="input" required autocomplete="new-password"
                                   @input="$el.setCustomValidity('')" @change="$el.setCustomValidity($el.value && $el.value !== $el.form.elements.password.value ? 'As duas senhas precisam ser iguais.' : '')">
                        </div>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Plano (pode trocar depois)</legend>
                    <div class="opcoes">
                        @foreach ($plans as $plan)
                            <label class="opcao" :class="plan === @js($plan->slug) && 'escolhida'">
                                <input type="radio" name="plan" value="{{ $plan->slug }}" x-model="plan" class="sr-only">
                                <b>{{ $plan->name }}</b>
                                <span>{{ $plan->price()->format() }}/mês</span>
                            </label>
                        @endforeach
                    </div>
                    @error('plan') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>

                <div class="campos">
                    <div>
                        <label class="confirma">
                            <input type="checkbox" name="terms" value="1" class="checkbox" @checked(old('terms')) required>
                            <span>Li e aceito os <a href="{{ route('legal.terms') }}" target="_blank" class="btn-link">termos de uso</a> e a <a href="{{ route('legal.privacy') }}" target="_blank" class="btn-link">política de privacidade</a>.</span>
                        </label>
                        @error('terms') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn-primary" :disabled="status === 'taken'">Criar minha conta grátis</button>
                </div>
            </form>
        </div>

        <aside class="papel-saida resumo">
            <div class="papel">
                <h2>O que você ganha no teste</h2>
                <ul class="papel-itens">
                    @foreach ([
                        ['Cardápio online no seu endereço', 'Compartilhe o link no Instagram e no WhatsApp.'],
                        ['Pedidos direto na cozinha', 'Com aviso sonoro e tempo de espera.'],
                        ['PDV, mesas e caixa', 'Tudo integrado, do balcão ao salão.'],
                        ['Seus dados protegidos', 'Backup diário e acesso por perfil de usuário.'],
                    ] as [$item, $text])
                        <li><b aria-hidden="true">1</b> {{ $item }} <small>{{ $text }}</small></li>
                    @endforeach
                </ul>
                <p class="papel-linha"><span>Teste, {{ $trial }} dias</span><span>0,00</span></p>
                <p class="papel-total"><span>Total hoje</span><strong>R$ 0,00</strong></p>
            </div>
        </aside>
    </div>
</x-layouts.site>
