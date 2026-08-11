import { money, points } from "@/lib/format";
import type { Excluded, ExclusionSection, Imputation, ReasonGroup, Warning } from "@/lib/payroll";

/**
 * What the calculation left out, on the same screen as the figures it left it
 * out of.
 *
 * Not behind a tab or a link: the assignment says this is the first thing that
 * gets read, and navigation would contradict that. Groups render collapsed so
 * the page stays scannable, and the count and the withheld amount are visible
 * without opening anything — those two numbers are what tell a reader whether
 * a group is worth opening at all.
 *
 * Built with <details>, which gets keyboard support and screen-reader semantics
 * from the browser rather than from code that has to be maintained.
 */
export function ExcludedPanel({
  excluded,
  imputed,
  warnings,
}: Readonly<{
  excluded: Excluded;
  imputed: readonly Imputation[];
  warnings: readonly Warning[];
}>) {
  return (
    <section className="excluded" aria-labelledby="excluded-heading">
      <h2 id="excluded-heading">
        Not counted
        <span className="tally">{excluded.totalCount} records</span>
      </h2>

      {excluded.totalCount === 0 ? (
        <p className="empty">
          Nothing was withheld. Every task and commit in the source data counted.
        </p>
      ) : (
        <div className="sections">
          <Section heading="Tasks" section={excluded.tasks} />
          <Section heading="Commits" section={excluded.commits} />
        </div>
      )}

      <Imputations imputed={imputed} />
      <Warnings warnings={warnings} />
    </section>
  );
}

function Section({ heading, section }: Readonly<{ heading: string; section: ExclusionSection }>) {
  if (section.reasons.length === 0) {
    return null;
  }

  return (
    <div>
      <h3>
        {heading}
        <span className="tally">{section.count}</span>
      </h3>
      {section.reasons.map((group) => (
        <Group key={group.code} group={group} />
      ))}
    </div>
  );
}

function Group({ group }: Readonly<{ group: ReasonGroup }>) {
  return (
    <details className="group">
      <summary>
        <span className="group-title">{group.title}</span>
        <code className="group-code">{group.code}</code>
        <span className="group-count">{group.count}</span>
        {group.impact !== undefined && (
          // The number that makes the report worth reading: "3 tasks excluded"
          // cannot be argued with, "$325 withheld" can.
          <span className="group-impact">
            {money(group.impact.amount)} withheld
            <span className="group-points"> ({points(group.impact.points)} pts)</span>
          </span>
        )}
      </summary>
      <ul>
        {group.items.map((item, index) => (
          <li key={`${item.id}-${String(index)}`}>
            <code>{item.id}</code>
            {item.subject !== null && <span className="subject">{item.subject}</span>}
            <span className="detail">{item.detail}</span>
          </li>
        ))}
      </ul>
    </details>
  );
}

/**
 * Kept apart from the exclusions on purpose. These tasks were paid; filing them
 * under a heading that says "not counted" would make that heading need a caveat.
 */
function Imputations({ imputed }: Readonly<{ imputed: readonly Imputation[] }>) {
  if (imputed.length === 0) {
    return null;
  }

  return (
    <details className="group aside">
      <summary>
        <span className="group-title">Estimates substituted from a median</span>
        <span className="group-count">{imputed.length}</span>
        <span className="group-impact">paid in full</span>
      </summary>
      <ul>
        {imputed.map((entry) => (
          <li key={entry.id}>
            <code>{entry.id}</code>
            <span className="detail">
              no estimate; paid {points(entry.median)} points, the median for &ldquo;{entry.type}
              &rdquo;
            </span>
          </li>
        ))}
      </ul>
    </details>
  );
}

function Warnings({ warnings }: Readonly<{ warnings: readonly Warning[] }>) {
  if (warnings.length === 0) {
    return null;
  }

  return (
    <details className="group aside">
      <summary>
        <span className="group-title">Paid despite looking wrong</span>
        <span className="group-count">{warnings.length}</span>
        <span className="group-impact">paid in full</span>
      </summary>
      <ul>
        {warnings.map((warning) => (
          <li key={warning.id}>
            <code>{warning.id}</code>
            <code className="group-code">{warning.code}</code>
            <span className="detail">{warning.detail}</span>
          </li>
        ))}
      </ul>
    </details>
  );
}
