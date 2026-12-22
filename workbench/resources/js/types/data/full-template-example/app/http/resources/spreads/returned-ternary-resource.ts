/**
 * A ternary of two literals `toArray()` returns whole, which publishes neither literal's keys (GH-161 B2a).
 *
 * @see Workbench\App\Http\Resources\Spreads\ReturnedTernaryResource
 */
export interface ReturnedTernaryResource
{
    by?: { name: string | null; email: string | null };
    id?: number;
}
