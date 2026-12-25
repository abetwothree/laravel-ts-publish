import type { User as CrmUser } from '../../../../crm/models';
import type { User as WorkbenchUser } from '../../../models';

/**
 * Index signatures beside keys and signatures TypeScript checks them against (GH-80, GH-161 C1).
 *
 * @see Workbench\App\Http\Resources\Spreads\SignatureCoverResource
 */
export interface SignatureCoverResource
{
    classes_under_pattern: { x_a: WorkbenchUser; [key: `x_${string}`]: CrmUser | WorkbenchUser | undefined };
    scalars_under_pattern: { x_a: number; [key: `x_${string}`]: string | number | undefined };
    keys_under_string: { name: string; [key: string]: number | string };
    class_under_string: { owner: WorkbenchUser; [key: string]: number | WorkbenchUser };
    pattern_under_string: { [key: `x_${string}`]: boolean | undefined; [key: string]: number | boolean | undefined };
    pattern_in_pattern: { [key: `total_${string}`]: number | string | undefined; [key: `total_label_${string}`]: string | undefined };
    same_type_under_string: { total: number; [key: string]: number };
}
