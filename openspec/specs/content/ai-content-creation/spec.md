# ai-content-creation Specification

## Purpose

Lets staff create storefront announcements (the banner bar above the header) and popups by describing them to the admin AI assistant in a chat message. The chat shows exactly what will be created in every shop language, nothing is created until the staff member approves it, every attempt is logged, and the admin Content lists mark what the assistant created.

## Requirements

### Requirement: Content creation follows the settings switch for changes

The admin AI assistant SHALL offer the `create_announcement` and `create_popup` tools only while the AI Assistant settings switch that allows the assistant to make changes is on. Neither tool SHALL have a toggle of its own, and neither SHALL be listed among the tools that can be enabled.

#### Scenario: Changes allowed

- **WHEN** an administrator has turned the switch on and a staff member with `ai:chat` and `content:manage` asks the assistant for an announcement
- **THEN** the assistant can use the announcement tool

#### Scenario: Changes not allowed

- **WHEN** the switch is off and staff ask the assistant for a popup
- **THEN** the assistant has no tool to create it, and no popup is created

### Requirement: A tool is offered only for an enabled Content resource

The announcement tool SHALL be offered only when the Announcements resource is enabled in the admin panel, and the popup tool only when the Popups resource is enabled.

#### Scenario: Popups disabled

- **WHEN** a shop has disabled the Popups resource in its Content configuration, or does not use the Content admin at all
- **THEN** the assistant has no tool to create a popup, and the announcement tool is unaffected by the Popups setting

### Requirement: Only staff who manage content can create it

The tools SHALL be offered only in the conversation of a staff member who can use the assistant and holds `content:manage` or is an administrator. If a tool is called for anyone else, it SHALL refuse and write nothing except the audit entry.

#### Scenario: Staff without the permission

- **WHEN** a staff member with `ai:chat` but without `content:manage` asks for an announcement
- **THEN** the assistant has no tool to create it, and no announcement is created

#### Scenario: Permission lost before approval

- **WHEN** a staff member loses `content:manage` after a popup summary was shown and then approves it
- **THEN** the tool refuses, and no popup is created

### Requirement: The tools only create new content

The tools SHALL only create new announcements and popups. They SHALL NOT change or delete any existing record.

#### Scenario: Request to change an existing popup

- **WHEN** staff ask the assistant to change the end date of an existing popup
- **THEN** no tool offers a way to change it, and the existing popup is unchanged

### Requirement: The staff member approves a summary of exactly what will be created

For a valid request, the chat SHALL show a summary of every setting the record will get, with Approve and Reject: every text in every shop language, and the defaults marked as defaults. The system SHALL build the summary from the validated request. Nothing SHALL be written before approval.

#### Scenario: Valid announcement request

- **WHEN** staff ask for "a banner: free shipping over 300 lei, until Sunday" in a shop with the languages Hungarian (default) and Romanian
- **THEN** the chat shows a summary with the Hungarian and Romanian text, the end on Sunday at the end of the day, and the default colours, closability, active state, sort order and start marked as defaults, with Approve and Reject, and no announcement exists yet

### Requirement: Only an approved request creates the record

A tool SHALL create the announcement or popup only after the staff member approves its summary, and SHALL create exactly what the summary showed. Rejecting the summary, or sending a new message instead of a decision, SHALL create nothing from that summary.

#### Scenario: Approved

- **WHEN** staff click Approve on a popup summary
- **THEN** the popup is created exactly as summarized and is shown on the storefront according to its settings

#### Scenario: Rejected

- **WHEN** staff click Reject on an announcement summary
- **THEN** no announcement is created, and the assistant is told the request was rejected

#### Scenario: Changed request

- **WHEN** staff answer a summary with "make the background green" instead of approving it
- **THEN** nothing is created from the first summary, and a new summary with the green background needs approval

### Requirement: An approval does not cover changed data

If, when the summary is approved, the request no longer passes validation or would create something other than the summary showed, the tool SHALL write nothing and SHALL return the reason or the new summary, so that a new summary can be approved.

#### Scenario: Popup order changed before approval

- **WHEN** a popup summary was shown without notes, another active popup on the same pages is created, and staff then approve the summary
- **THEN** no popup is created, and the tool returns the new summary with the note about the other popup

### Requirement: One approved request creates at most one record

An approved request SHALL create at most one announcement or popup, even if its execution is retried.

#### Scenario: Execution retried

- **WHEN** the approved request is executed a second time, for example by a retried job
- **THEN** no second record is created, and the result names the record created the first time

### Requirement: Texts are given in every shop language

Every text a request gives SHALL have a value for every language of the shop, and the summary SHALL show each. A text missing a shop language SHALL be refused without asking for approval, naming the missing languages so the assistant translates. A language the shop does not have SHALL be refused. The tools SHALL tell the assistant to write each text in the language of its code whatever language the staff member wrote in: the staff member's wording only under the language it is written in, translated by the assistant into every other shop language, the default one included.

#### Scenario: Staff write in a language other than the default

- **WHEN** a shop has English (default) and Hungarian and staff write the request in Hungarian
- **THEN** the assistant gives the Hungarian wording as the Hungarian text and its English translation as the English text, never the Hungarian wording as the English text

#### Scenario: Missing translation

- **WHEN** a shop has Hungarian and Romanian and the assistant gives the announcement text only in Hungarian
- **THEN** the tool refuses it, naming Romanian as missing, and no summary is shown for approval

#### Scenario: Stored per language

- **WHEN** staff approve an announcement with Hungarian and Romanian text
- **THEN** the announcement's text is stored with one value per language, as the admin form stores it

### Requirement: The assistant words copy but asks for facts

The tools SHALL tell the assistant that it may word titles, texts and labels from what the staff member described and translate them, but SHALL NOT invent URLs, discount codes, dates or amounts: when one is needed and not given, the assistant SHALL ask the staff member.

#### Scenario: Button without a URL

- **WHEN** staff ask for a popup with a "Shop now" button but give no address for it
- **THEN** the tool refuses the request, saying the button needs a URL, and the assistant asks the staff member for it

### Requirement: Links and buttons need both a URL and a label

An announcement link and a popup button SHALL each be given with both a URL and a label, or with neither. A URL SHALL be an absolute `http` or `https` URL of at most 2048 characters. Anything else SHALL be refused without asking for approval.

#### Scenario: Label without a URL

- **WHEN** the assistant gives an announcement link label but no link URL
- **THEN** the tool refuses it, saying the link needs a URL

#### Scenario: Not an absolute web address

- **WHEN** the assistant gives `javascript:alert(1)` or `/sale` as a popup button URL
- **THEN** the tool refuses it, saying the URL must be an absolute http or https address

### Requirement: Announcement settings

The announcement tool SHALL accept: the text (required, with bold and italic), a link URL and label, background and text colours as hex codes, whether visitors can close it, active, a sort order of 0 or more, start and end. A date without a time SHALL start or end at the day's boundary in the application timezone.

#### Scenario: Closable red banner

- **WHEN** staff approve the summary for a closable announcement with a red background and white text
- **THEN** the announcement is stored with that text, those hex colours and closable on, and the storefront shows it above the header with a close button

#### Scenario: Invalid colour

- **WHEN** the assistant gives `red` as a colour
- **THEN** the tool refuses it, saying a colour must be a hex code such as #dc2626

### Requirement: Announcement defaults

When a request does not give them, an announcement SHALL be active, have sort order 0, start immediately with no end, use the storefront's primary colour as background and the configured default text colour, and not be closable. The summary SHALL mark each as a default.

#### Scenario: Minimal announcement

- **WHEN** staff approve the summary for an announcement that gives only the text
- **THEN** the announcement is active, sort order 0, has no start or end, uses the default colours, cannot be closed, and shows on the storefront at once

### Requirement: Popup settings

The popup tool SHALL accept: the title (required), the body (with bold, italic, lists and links), a discount code of at most 100 characters, a button label and URL, the page types it shows on, a delay of 0 or more seconds, a width from 30 to 100 percent, show once, active, a sort order of 0 or more, start and end. An unknown page type SHALL be refused, naming the known ones.

#### Scenario: Product page popup

- **WHEN** staff approve the summary for a popup on product pages only, after 10 seconds, with the code `WINTER10`
- **THEN** the popup is stored with those pages, delay and code, and the storefront shows it only on product pages

#### Scenario: Unknown page type

- **WHEN** the assistant gives `landing` as a page type
- **THEN** the tool refuses it and lists the known page types: home, collection, product, search, cart, checkout, blog, other

### Requirement: Popup defaults

When a request does not give them, a popup SHALL show on every page type after 5 seconds, at 60% width, once per visitor, be active, have sort order 0, and start immediately with no end. The summary SHALL mark each as a default.

#### Scenario: Minimal popup

- **WHEN** staff approve the summary for a popup that gives only a title and a body
- **THEN** the popup shows on every page type after 5 seconds, at 60% width, once per visitor, from now with no end

### Requirement: Common settings are validated like the admin forms

The tools SHALL refuse, without asking for approval: an end that is not after the start, a date that cannot be read, a negative sort order or delay, a popup width outside 30–100, and texts longer than the admin forms allow. All problems of one request SHALL be reported together.

#### Scenario: End before start

- **WHEN** staff ask for an announcement that starts on 10 December and ends on 1 December
- **THEN** the tool refuses it, saying the end must be after the start

#### Scenario: Several problems

- **WHEN** a popup request has a width of 120% and a button label without a URL
- **THEN** one refusal names both problems

### Requirement: The popup summary notes overlapping popups

The storefront shows one popup per page: the first active one by sort order, then by age. When the new popup is active and an active popup shares at least one page type with it and overlaps its dates, the summary SHALL note that popup by title and ID, the shared page types, and which of the two the storefront shows there. The note SHALL NOT prevent approval.

#### Scenario: Existing popup comes first

- **WHEN** an active popup "Newsletter" (sort order 0) shows on every page and staff ask for a new product page popup with the default sort order
- **THEN** the summary notes that "Newsletter" shows on product pages instead of the new popup while both are active, and staff can still approve it

#### Scenario: New popup comes first

- **WHEN** an active popup "Newsletter" has sort order 5 and staff ask for a new home page popup with sort order 1
- **THEN** the summary notes that the new popup shows on the home page instead of "Newsletter" while both are active

### Requirement: The popup summary checks the discount code

When a popup has a discount code, the summary SHALL name the discount whose coupon matches it (case-insensitive) by name and ID, or note that no discount uses that code. The note SHALL NOT prevent approval.

#### Scenario: Code of an existing discount

- **WHEN** a discount "Winter sale" has the coupon `WINTER10` and staff ask for a popup with the code `winter10`
- **THEN** the summary shows the code with the discount "Winter sale" and its ID

#### Scenario: Unknown code

- **WHEN** no discount has the coupon `SPRING5` and staff ask for a popup with that code
- **THEN** the summary notes that no discount uses `SPRING5`, and staff can still approve it

### Requirement: Created content reaches the storefront at once

After creation, the storefront SHALL show the new announcement or popup on the next page load that its schedule and pages allow, without waiting for the content cache to expire. The tool result SHALL include the record's ID and its admin edit URL.

#### Scenario: Announcement visible at once

- **WHEN** the storefront has cached its announcements and staff then approve a new announcement that starts immediately
- **THEN** the next storefront page shows the new announcement

#### Scenario: Result links the record

- **WHEN** a popup is created
- **THEN** the tool result contains the popup's ID and its admin edit URL

### Requirement: Every attempt is logged

The system SHALL write an `ai-assistant` activity log entry every time a tool is called, refused calls included, as for the discount tool: the staff member as causer, their latest chat message, the conversation and tool call IDs, the tool name, the arguments, the outcome, and the summary or message returned to the assistant. A created record SHALL be the entry's subject.

#### Scenario: Outcomes

- **WHEN** calls are shown for approval, are approved and create the record, are refused as invalid, lack permission, or fail while saving
- **THEN** their entries record the outcome `requested`, `created`, `invalid`, `denied` or `failed` respectively

#### Scenario: Successful creation

- **WHEN** an announcement is created after approval
- **THEN** an `ai-assistant` activity entry exists with the staff member as causer, the announcement as subject, the tool `create_announcement`, outcome `created`, and the chat message, tool call ID and arguments in its properties

### Requirement: Creation is all-or-nothing

A tool SHALL write the record and its `created` audit entry atomically. If saving fails, nothing SHALL be written, and the tool SHALL return a message saying the record was not created.

#### Scenario: Failure while saving

- **WHEN** writing the `created` audit entry fails after the popup row was written
- **THEN** no popup remains, and the assistant reports that the popup was not created

### Requirement: The Content lists mark what the assistant created

Every announcement and popup a tool creates SHALL be marked as created by the assistant. The admin Announcements and Popups lists SHALL show an "AI" badge for marked records in a column of their own, sortable like the date columns. Records created in any other way SHALL show no badge, and editing a record in the admin SHALL keep its mark.

#### Scenario: Badge in the list

- **WHEN** one announcement was created by the assistant and another in the admin
- **THEN** the Announcements list shows the AI badge for the first and no badge for the second

#### Scenario: Sorting by the badge

- **WHEN** staff sort the Popups list by the AI column in descending order
- **THEN** the popups the assistant created come first
