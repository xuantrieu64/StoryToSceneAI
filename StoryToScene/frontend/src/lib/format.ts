export function formatNumberVN(value: number | string) {
    const number = Number(value);

    if (!Number.isFinite(number)) return '0'

    return new Intl.NumberFormat('vi-VN').format(number)
}