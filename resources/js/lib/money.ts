// Money arrives from the server as whole nanodollars (1 USD = 1,000,000,000), never floats. These helpers only format it.

/** Exact, all nine decimals: "0.081545000". */
export function exactUsd(nano: number): string {
    const sign = nano < 0 ? '-' : '';
    const digits = String(Math.abs(nano)).padStart(10, '0');

    return `${sign}${digits.slice(0, -9)}.${digits.slice(-9)}`;
}

/**
 * For reading at a glance: "$0.0815". Amounts under a cent keep enough digits to stay meaningful ("$0.000420").
 * Display rounding only; the exact figure is always available via exactUsd (shown on hover).
 */
export function usd(nano: number | null | undefined): string {
    if (nano === null || nano === undefined) {
        return '—';
    }

    const dollars = nano / 1e9;
    const digits = Math.abs(dollars) >= 0.01 || nano === 0 ? 4 : 6;

    return `${dollars < 0 ? '-' : ''}$${Math.abs(dollars).toFixed(digits)}`;
}

/** Balances: "$12.34", or more digits when it isn't a whole cent. */
export function balance(nano: number): string {
    const dollars = nano / 1e9;

    return `$${dollars.toFixed(Number.isInteger(nano / 1e7) ? 2 : 4)}`;
}
