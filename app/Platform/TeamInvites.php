<?php

namespace App\Platform;

use App\Platform\Models\PlatformUser;
use App\Platform\Notifications\TenantNotice;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Convite para a equipe da plataforma: a pessoa recebe por e-mail um link assinado (72 h)
 * para escolher a senha; depois entra e configura o 2FA. O link deixa de valer quando a
 * senha muda (a assinatura leva um pedaço do hash da senha atual).
 */
final class TeamInvites
{
    public const HOURS = 72;

    public static function invite(string $name, string $email, string $role): PlatformUser
    {
        $member = PlatformUser::create([
            'name' => trim($name),
            'email' => $email,
            'role' => $role,
            // Senha impossível de adivinhar até a pessoa escolher a dela pelo link.
            'password' => Str::password(40),
        ]);

        self::send($member);

        return $member;
    }

    public static function send(PlatformUser $member): void
    {
        Notification::route('mail', $member->email)->notify(new TenantNotice(
            'Convite para a equipe do '.config('app.name'),
            [
                "Olá, {$member->name}! Você foi convidado para o admin da plataforma ".config('app.name').'.',
                'Escolha a sua senha pelo botão abaixo. No primeiro acesso, vamos pedir para configurar um aplicativo autenticador (Google Authenticator, 1Password...) no celular.',
            ],
            'Escolher minha senha',
            self::link($member),
            details: [
                'Perfil' => $member->role === PlatformUser::ROLE_ADMIN ? 'Admin' : 'Suporte',
                'Entrar com' => $member->email,
                'O link vale por' => self::HOURS.' horas',
            ],
            title: 'Você foi convidado para a equipe',
        ));
    }

    public static function link(PlatformUser $member): string
    {
        return URL::temporarySignedRoute('platform.invite', now()->addHours(self::HOURS), ['member' => $member->id, 'v' => self::version($member)]);
    }

    /** Muda quando a senha muda: o link usado (ou de uma senha antiga) para de valer. */
    public static function version(PlatformUser $member): string
    {
        return substr(hash('sha256', (string) $member->getAuthPassword()), 0, 16);
    }

    /** Ainda não entrou nenhuma vez. */
    public static function pending(PlatformUser $member): bool
    {
        return $member->last_login_at === null;
    }
}
