import { api } from "@/lib/api";
import type { Plan, PlansResponse } from "@/types/plan";

export async function getPlans(): Promise<Plan[]> {
    const response = await api.get<PlansResponse>("/plans");
    return response.data.plans;
}