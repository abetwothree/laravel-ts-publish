/**
 * A ternary of two literals `toArray()` returns whole, which publishes each literal's keys optional (GH-161 B2r).
 *
 * @see Workbench\App\Http\Resources\Spreads\ReturnedTernaryResource
 */
export interface ReturnedTernaryResource
{
    by?: { name: string | null; email: string | null };
    id?: number;
}
