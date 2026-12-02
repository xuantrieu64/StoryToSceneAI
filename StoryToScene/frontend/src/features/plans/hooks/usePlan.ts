import { planService } from "@/services/planService";
import type { Plan } from "@/types/plan";
import { useEffect, useState } from "react";


export function usePlans() {
    const [plans, setPlans] = useState<Plan[]>([]);
    const [isLoading, setIsLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        const controller = new AbortController();

        const fetchPlans = async () => {
            try {
                setIsLoading(true);
                setError(null);
                const plans = await planService.getPlans();
                setPlans(plans);
            } catch (err) {
                setError("Không thể tải danh sách gói.");
            } finally {
                setIsLoading(false);
            }
        };
        fetchPlans();
        return () => controller.abort();
    }, [])
    return { plans, isLoading, error };

}