# Frontend Prototype Mode

Use `@Product Design` to explore Gateway UI, mock up a new page, or build an interactive frontend for review before backend integration. SDD and TDD remain the default for functional development.

## Entry criteria

- Identify the target screen or flow, intended users, what they need to accomplish, and the interactions to demonstrate. Work can begin when these are clear enough to explore or verify.
- The work can be completed with visual references, existing UI, or isolated mock data. Work that needs real data access, persistence, server-side validation, authorization changes, or business rules belongs in SDD and TDD. For mixed requests, keep the prototype phase isolated and hand off the functional scope separately.
- Keep the brief lightweight. A chat message or issue note can capture the goal, reference, interaction scope, and open questions. Routine visual adjustments can use the existing page and patterns as their reference.

## Product Design workflow

Invoke the focused skills that match the task and use the existing [Gateway design system](../../DESIGN.md) throughout.

| Stage | When and how to use it |
| --- | --- |
| Design context · `$get-context` | For new design or prototype work, confirm the purpose, users, requirements, and key interactions. Read `DESIGN.md` and inspect related Blade pages, CSS tokens, layouts, and reusable components. |
| Design exploration · `$ideate` | Generate Gateway-aligned visual alternatives when a design direction is open. Obtain user approval of the chosen mockup before implementing it. An already approved visual reference satisfies this step. |
| Frontend prototyping · `$image-to-code` | Implement the approved reference as a local, interactive Blade prototype. Reuse Alpine.js, `<x-ui.*>`, `<x-icons.*>`, and existing styles. Simulate relevant states and actions using isolated synthetic fixtures or browser-local state. |
| Design verification · `$design-qa` | Compare the rendered prototype and approved reference at matching viewports and states. In the browser, confirm Gateway consistency, responsive layout at relevant widths, and the main interactions, including keyboard and focus behavior where applicable. Record any remaining differences or blocked checks. |
| UX review · `$audit` | Use for an existing page or a completed prototype when UX feedback is in scope. Capture the relevant screens and report usability and accessibility findings tied to evidence. Audit-only work can start here and end with findings. |

For a minor adjustment to an existing pattern, inspect the owning component, use the existing UI as the reference, and run checks suited to the change. Use ideation when there is a design decision to make. Use design QA when there is an approved reference and an implementation to compare.

## Boundaries

- `DESIGN.md` is authoritative. Preserve Gateway's theme, visual identity, Blade and Alpine.js architecture, and component patterns. Resolve differences between a proposed mockup and the design system before coding. Use the plugin's visual workflow within the existing stack. Alternate frameworks, starter apps, and design systems are outside this mode.
- Use a local preview and synthetic data. Keep mock interactions isolated from production routes and services. Exclude real records, credentials, and private assets from fixtures and plugin inputs.
- Preserve authentication, account-status checks, role authorization, CSRF, data isolation, and compliance feature gates. Keep backend logic, database changes, and business-rule decisions in the functional workflow.

## Exit and handoff

- **Exploration only.** Deliver the visual alternatives and record the selected direction when the user approves it. An exploratory handoff may end with a decision pending.
- **Interactive prototype.** Provide the approved reference and a local preview or reproducible way to open it. Report the viewport and interaction checks, any accepted differences, and which behaviors are mocked. Browser verification requires a rendered preview. If a check is blocked, identify it in the handoff and leave verification pending.
- **UX audit only.** Deliver the findings and supporting evidence for the evaluated flow.
- **Production integration.** When real behavior is in scope, carry the approved design and verified interactions into the applicable spec using the [existing template](../specs/_template.md). Identify mocked behaviors, open business decisions, and production acceptance criteria before normal SDD and TDD proceed. Visual approval covers the design. Production behavior still follows the applicable business rules, security requirements, and feature gates.
