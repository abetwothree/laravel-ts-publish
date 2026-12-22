import { type AsEnum } from '@tolki/ts';

import { Role } from '../../../enums';
import type { Profile } from '../../../models';
import type { PostResource } from '..';

/**
 * Walk bases over an earlier key, `??=` of a key the walk lacks, resource spreads in merges (GH-161 B2a, B2b, B3, B6).
 *
 * @see Workbench\App\Http\Resources\Spreads\BaseFormsSpreadResource
 */
export interface BaseFormsSpreadResource
{
    ternary_local_coalesced: { id: number; by: string };
    ternary_local_given_key: { id: number; by: { name: string | null; email: string | null } | string; tone: string };
    match_local_given_key: { id: number; by: { name: string | null; email: string | null } | string; tone: string };
    elvis_local_given_key: { id: number; by: { name: string | null; email: string | null } | string; tone: string };
    elvis_base_helper: { id: number; by: { name: string | null; email: string | null } | string };
    plus_assigned_ternary_helper: { id: number; by: string; n: number };
    ternary_base_in_if_helper: { id: number; by: { name: string | null; email: string | null } | string; n?: number };
    merged_ternary_helper: { id: number; by: string; n: number };
    copied_ternary_helper: { id: number; by: string };
    nested_coalesced_helper: { row: { id: number; by: string } };
    static_coalesced_helper: { id: number; by: string };
    flag_then_coalesced_helper: { id: number; by: string };
    coalesced_under_exact_return: { id: number; by: string };
    documented_coalesced_helper: { id: number; by: string };
    ternary_only_helper: { id: number; by: { name: string | null; email: string | null } | string };
    match_base_helper: { id: number; by: { name: string | null; email: string | null } | string };
    returned_ternary_helper: { id: number; by: { name: string | null; email: string | null } | string };
    old_coalesce_idiom_helper: { id: number; by: string };
    plus_default_over_ternary: { by: string };
    joined_local_base: { a: number | string; c: number };
    returned_whole_ternary: { by?: { name: string | null; email: string | null }; id?: number };
    ternary_base_unheld_coalesce: { id: number; by: string; n?: number };
    literal_base_unheld_coalesce: { id: number; by: string; n: number };
    helper_base_unheld_coalesce: { id: number; by: string; n: number };
    unheld_coalesce: { a: number; b: string };
    match_throw_arm_helper: { id: number; by: { name: string | null; email: string | null } | string };
    elvis_when_only_under_id: { id: number; by?: string };
    credited_title: string;
    credited_flag: boolean;
    name: string | null;
    email: string | null;
    closure_merged: { name: string | null; email: string | null };
    closure_variable_merged: { name: string | null; email: string | null };
    local_merged: { name: string | null; email: string | null };
    helper_merged: { name: string | null; email: string | null };
    user_merged: { id: number; name: string; email: string; role: AsEnum<typeof Role> | null; profile?: Profile | null; posts?: PostResource[]; phone?: string | null; avatar?: string; posts_count?: number; comments_count?: number };
}
