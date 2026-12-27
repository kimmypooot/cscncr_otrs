export interface DuplicateGroup {
    key: string;
    person: string;
    /** Nothing speaks against these being one person. */
    likely: boolean;
    reasons: string[];
    warnings: string[];
    /** The email suggested to keep. */
    keep: string;
    twice: boolean;
    accounts: {
        email: string;
        names: string[];
        mobiles: string[];
        birthdate: string | null;
        agency: string;
        hasPassword: boolean;
        sharedWith: number;
        trainings: {
            id: number;
            name: string;
            date: string | null;
            status: string;
            twice: boolean;
        }[];
    }[];
}
