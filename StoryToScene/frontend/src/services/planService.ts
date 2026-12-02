import { api } from "@/lib/api";
import type { Plan } from "@/types/plan";


export const planService = {
    async getPlans(): Promise<Plan[]> {
        const { data } = await api.get<Plan[]>("/plans");
        return data;
    },

    async getPlanById(id: number): Promise<Plan> {
        const { data } = await api.get<Plan>(`/plans/${id}`);
        return data;
    },
}