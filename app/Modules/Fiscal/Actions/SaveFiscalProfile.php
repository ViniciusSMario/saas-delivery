<?php

namespace App\Modules\Fiscal\Actions;

use App\Modules\Access\Audit;
use App\Modules\Fiscal\FiscalCodes;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Fiscal\TaxRegime;
use Illuminate\Validation\ValidationException;

class SaveFiscalProfile
{
    /** @param  array<string, string|int|null>  $data  campos de FiscalProfile, já no formato certo */
    public function handle(?FiscalProfile $profile, array $data, TaxRegime $regime): FiscalProfile
    {
        $isNew = $profile === null;
        $profile ??= new FiscalProfile;
        $data['name'] = trim((string) $data['name']);

        if (FiscalProfile::whereRaw('lower(name) = lower(?)', [$data['name']])->whereKeyNot($profile->getKey())->exists()) {
            throw ValidationException::withMessages(['name' => 'Já existe um grupo com este nome.']);
        }

        $this->assertAcceptedBySefaz($data, $regime);

        // Alíquota e redução só existem nos códigos que as usam: nada de sobra de um código anterior.
        $data['icms_rate'] = in_array($data['icms_code'], ['00', '20'], true) ? $data['icms_rate'] : null;
        $data['icms_reduction'] = $data['icms_code'] === '20' ? $data['icms_reduction'] : null;

        $profile->fill($data)->save();
        Audit::record($isNew ? 'fiscal_profile.created' : 'fiscal_profile.updated', $profile, $isNew ? ['nome' => $profile->name] : Audit::diff($profile));

        return $profile;
    }

    public function delete(FiscalProfile $profile): void
    {
        if ($profile->categories()->exists() || $profile->products()->exists() || $profile->addonGroups()->exists()) {
            throw ValidationException::withMessages(['list' => "O grupo {$profile->name} está em uso no cardápio. Troque o grupo desses itens antes de excluir."]);
        }

        Audit::record('fiscal_profile.deleted', $profile, ['nome' => $profile->name]);
        $profile->delete();
    }

    /** Combinações que a SEFAZ recusa (rejeições 382, 383, 386, 590, 591 e 806). */
    private function assertAcceptedBySefaz(array $data, TaxRegime $regime): void
    {
        $st = FiscalCodes::isSt($data['icms_code']);

        $errors = array_filter([
            'icms_code' => FiscalCodes::acceptsIcms($regime, $data['icms_code']) ? null
                : ($regime->usesCsosn() ? 'No Simples e no MEI, escolha um CSOSN.' : 'Neste regime, escolha um CST.'),
            'cfop' => match (true) {
                $st && $data['cfop'] !== '5405' => 'Produto com ST usa o CFOP 5405.',
                ! $st && $data['cfop'] === '5405' => 'O CFOP 5405 é só para produto com ST. Troque o CFOP ou a situação do ICMS.',
                default => null,
            },
            'cest' => $st && blank($data['cest']) ? 'Produto com ST precisa do CEST.' : null,
            'icms_rate' => in_array($data['icms_code'], ['00', '20'], true) && blank($data['icms_rate']) ? 'Informe a alíquota do ICMS.' : null,
            'icms_reduction' => $data['icms_code'] === '20' && blank($data['icms_reduction']) ? 'Informe a redução da base.' : null,
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
