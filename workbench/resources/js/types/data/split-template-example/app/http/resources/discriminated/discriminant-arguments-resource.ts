/**
 * Nested literals whose keys follow a sibling key's value, each passed to a method before it is sent: the resource's
 * own, a static one called by its class's name, one handed a local, and one that wraps it (GH-161).
 *
 * @see Workbench\App\Http\Resources\Discriminated\DiscriminantArgumentsResource
 */
export interface DiscriminantArgumentsResource
{
    method_when: { pinned: boolean; until?: number };
    method_ternary: { pinned: boolean; v: string | number; z?: number };
    static_when: { pinned: boolean; until?: number };
    local_ternary: { pinned: boolean; v: string | number; z?: number };
    wrapped_when: { data: { pinned: true; until: number } | { pinned: false; until?: never } };
}
