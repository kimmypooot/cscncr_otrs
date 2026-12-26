/** The Commission's five-point scale, strongest first, as on the paper form. */
export const SCALE = [
    { value: 5, label: 'Strongly Agree' },
    { value: 4, label: 'Agree' },
    { value: 3, label: 'Neither Agree nor Disagree' },
    { value: 2, label: 'Disagree' },
    { value: 1, label: 'Strongly Disagree' },
];

export interface RatingSummary {
    count: number;
    average: number | null;
    averages: Record<string, number | null>;
    comments: string[];
}

export const rating = (value: number | null) => value?.toFixed(2) ?? '—';
