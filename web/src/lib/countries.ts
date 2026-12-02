import data from "./countries.json";

/** Country -> { state/province -> 3-letter code }, copied from the PHP site. */
export const worldCountriesAndStates = data as Record<string, Record<string, string>>;

/** Nigeria first, Other last, the rest alphabetical. */
export function countriesList(): string[] {
  const rest = Object.keys(worldCountriesAndStates)
    .filter((c) => c !== "Nigeria" && c !== "Other")
    .sort();
  return ["Nigeria", ...rest, "Other"];
}

export function graduationYears(): number[] {
  const years: number[] = [];
  for (let y = new Date().getFullYear(); y >= 1970; y--) years.push(y);
  return years;
}
