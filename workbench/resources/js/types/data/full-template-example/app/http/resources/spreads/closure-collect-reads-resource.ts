/**
 * Merge closures whose returns include a partly read variable; collect() of a value or [] (GH-121 B7, GH-153 B8).
 *
 * @see Workbench\App\Http\Resources\Spreads\ClosureCollectReadsResource
 */
export interface ClosureCollectReadsResource
{
    values_of_keyed_local: string[];
    collected_keyed_local: string[];
    values_of_nullable_map: string[];
    collected_nullable_map: string[];
    values_of_nullable_shape: string[];
    collected_nullable_shape: string[];
    values_of_nullable_list: string[];
    collected_nullable_list: string[];
    collected_split_or_empty: { pinned: true; place: string } | { pinned: false; place: number } | never[];
    merged_when_lone_variable?: number;
    merged_literal_beside_variable: number;
    merged_variable_beside_literal?: number;
    merged_variable_beside_empty_guard?: boolean | number;
    merged_variable_returned_twice: number;
    merged_literal_beside_appended: number;
    merged_appended_beside_literal?: number;
    merged_when_literal_beside_variable?: number;
    merged_when_variable_beside_literal?: number;
    merged_if_variable?: number;
    merged_else_variable?: string | number;
}
