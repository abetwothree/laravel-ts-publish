/**
 * Values written whole into a local that no typed seed may start a walk from, each keeping its reading (GH-161 C2).
 *
 * @see Workbench\App\Http\Resources\Spreads\SeedGuardsResource
 */
export interface SeedGuardsResource
{
    seed_in_one_ternary_arm: unknown;
    row_id: number;
    row_name: string;
    row_note: string;
    partly_declared_given_key: unknown;
    helper_mixed_member_given_key: { a: number; b: number | string; n: number };
    mixed_member_given_key: unknown;
    map_written_in_loop: unknown;
    ternary_body_key_unset: unknown;
    helper_union_given_key: unknown;
    helper_union_key_unset: unknown;
}
