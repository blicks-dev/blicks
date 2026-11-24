## Description

Accordion holds items that open to show what is under them: questions and answers, the days of a trip, details a visitor reads only if they want to. Each item is a title and a panel, both made of blocks. On the page it is the browser's own `<details>`, so it works without JavaScript and the browser's find-in-page opens a closed item that holds the words it found.

For items that come from data — a trip's days, its FAQs, any list — use a Loop with the Accordion layout instead: it has the same settings and draws the same markup.

## Controls

### fold

The Accordion's settings. **Look**: Lines between the rows, Cards, or Plain. **Icon**: a chevron, plus and minus, or none, on the left or the right. **Space between** the items. **One open at a time**: opening an item closes the one that was open. **First item open** when the page loads. **Expand all button** above the items. **Mark up as FAQ for search**: FAQPage data for search engines, each title a question and its panel the answer.

## Tips

- Style an item when it is open under **Style › States › On**, or a title's or panel's blocks under **Card on**: an open item counts as on.
- Give an item an HTML anchor under **More**, and a link to `#that-anchor` opens it and scrolls to it.
- Turn on FAQ for search on one Accordion per page.
