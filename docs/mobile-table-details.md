# Mobile table details

Student, professor, and coordinator list pages include `partials.mobile-table-details`.
On screens below 768px, supported tables show a compact record card, its status,
original actions, and a **View details** button. The dialog presents read-only
column values. Actions and selection controls stay in the original row so their
handlers, forms, and permissions are preserved.

Desktop and print retain the original table layout. Filtering, sorting, and paging
remain managed by each page's existing table implementation. The shared script
handles DataTables redraw events and dynamically replaced table rows.
Hidden action menus remain hidden until their existing Actions modal opens.
Report measurement, print pages, and generated previews are excluded; the print
paginator also strips mobile annotations from any copied table markup.

The component supports tables with one header row and at least three columns.
Tables inside existing dialogs and print previews, multi-level headers, and editable
rating/select/textarea tables retain their existing layout. Empty and summary rows
do not receive a details button. Add `data-mobile-details="off"` to a table, or wrap
it in an element with `data-mobile-details-ignore`, to opt out.

Page-specific summaries can set `data-mobile-primary="Question"` and
`data-mobile-visible="Section,Score"` using exact header labels. Add
`data-mobile-no-details` when all relevant fields are already visible, as on
evaluation rating cards. Professor class cards use `data-mobile-layout="class"`
for a two-column action grid with explicit mobile captions. Print-only requirement
lists stay hidden on screen; their existing buttons open the requirement dialogs.

The dialog uses native keyboard focus containment, Escape and Close buttons,
focus restoration, plain-text field rendering, and dark-mode styling. No network
request or database change is required to open a record.

Run the browser regression with Chrome installed:

```text
node --test tests/Browser/mobile-table-details.test.cjs
```

Set `CHROME_BIN` if Chrome is not in its default Windows location. Synthetic browser
preview screenshots are generated in `storage/app/testing/mobile-tables/`.
