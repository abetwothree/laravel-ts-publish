/**
 * Branched and merged bases that fall back, each in its own spread unit, at develop's reading (GH-161 B2a, B2b).
 *
 * @see Workbench\App\Http\Resources\Spreads\BranchedBaseFallbackResource
 */
export interface BranchedBaseFallbackResource
{
    elvis_when_only_alone: Record<string, unknown>;
    unset_payer_row: unknown;
    unset_secret_row: unknown;
    when_overwrite_payer_row: unknown;
    maybe_unset_payer_row: unknown;
    template_row: Record<string, unknown>;
}
