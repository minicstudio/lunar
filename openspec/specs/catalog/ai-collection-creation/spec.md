# ai-collection-creation Specification

## Purpose

Lets staff create collections, and subcollections attached to them, by describing them to the admin AI assistant in a chat message. The chat shows the whole new tree in every shop language and the storefront settings. Nothing is created until the staff member approves it. Every attempt is logged, and the admin marks what the assistant created.

## Requirements

### Requirement: Collection creation follows the settings switch for changes

The admin AI assistant SHALL offer the `create_collections` tool only while the AI Assistant settings switch that allows the assistant to make changes is on. The tool SHALL NOT have a toggle of its own and SHALL NOT be listed among the tools that can be enabled.

#### Scenario: Changes allowed

- **WHEN** an administrator has turned the switch on and a staff member with `ai:chat` and `catalog:manage-collections` asks the assistant for a collection
- **THEN** the assistant can use the collection tool

#### Scenario: Changes not allowed

- **WHEN** the switch is off and staff ask the assistant for a collection
- **THEN** the assistant has no tool to create it, and no collection is created

### Requirement: Only staff who manage collections can create them

The tool SHALL be offered only in the conversation of a staff member who can use the assistant and holds `catalog:manage-collections` or is an administrator. If the tool is called for anyone else, it SHALL refuse and SHALL write nothing except the audit entry.

#### Scenario: Staff without the permission

- **WHEN** a staff member with `ai:chat` but without `catalog:manage-collections` asks for a collection
- **THEN** the assistant has no tool to create it, and no collection is created

#### Scenario: Permission lost before approval

- **WHEN** a staff member loses `catalog:manage-collections` after a summary was shown and then approves it
- **THEN** the tool refuses, and no collection is created

### Requirement: One request creates a tree of new collections

One request SHALL be able to create several collections, each with subcollections at any depth. Every subcollection SHALL be created under the new collection the request names as its parent, after any siblings listed before it. At most 50 collections SHALL be created per request, and at most 10 when the request fills any attribute other than the name.

#### Scenario: Collection with subcollections

- **WHEN** staff approve the summary for "Men" with the subcollections "Shirts", "Trousers" and "Shoes"
- **THEN** "Men" is created, and "Shirts", "Trousers" and "Shoes" are created under it in that order

#### Scenario: Two levels below

- **WHEN** staff approve the summary for "Men" > "Shoes" > "Sneakers"
- **THEN** "Sneakers" is created under "Shoes", and "Shoes" under "Men"

#### Scenario: Too many collections

- **WHEN** a request would create 60 collections
- **THEN** the tool refuses it, saying at most 50 collections can be created at once

#### Scenario: Too many collections with attributes

- **WHEN** a request fills the heading of 12 new collections
- **THEN** the tool refuses it, saying at most 10 collections can be created at once when attributes are filled

### Requirement: New collections go under an existing collection or at the root of a group

The new top-level collections SHALL be created as the last children of the existing parent collection the request names, in that parent's collection group. When no parent is named, they SHALL be created as root collections of a collection group, after the existing roots.

#### Scenario: Under an existing collection

- **WHEN** staff ask to add "Sale" under the existing collection "Women" and approve the summary
- **THEN** "Sale" is created as the last child of "Women", in the group of "Women"

#### Scenario: Root collection

- **WHEN** staff ask for a new "Gifts" collection without naming a parent in a shop with one collection group, and approve the summary
- **THEN** "Gifts" is created as the last root collection of that group

### Requirement: The parent collection must be identified exactly

The request SHALL name the parent collection by name or by ID. A name that matches no collection SHALL be refused. A name that matches several collections SHALL be refused, listing up to five of them with their full path and ID, so the assistant asks which one is meant.

#### Scenario: Ambiguous parent

- **WHEN** staff ask to add "Sale" under "Shoes" and both "Men > Shoes" and "Women > Shoes" exist
- **THEN** the tool refuses it, listing both with their paths and IDs, and the assistant asks which one is meant

#### Scenario: Unknown parent

- **WHEN** staff ask to add a collection under "Kitchen" and no collection matches it
- **THEN** the tool refuses it, saying no collection matches "Kitchen"

### Requirement: The collection group is asked for only when there is a choice

Without a parent, the new root collections SHALL go into the collection group the request names. When the request names none, the shop's only group SHALL be used and marked as a default in the summary. With several groups, the request SHALL be refused, listing every group with its ID.

#### Scenario: One group

- **WHEN** a shop has only the group "Main" and staff ask for a root collection
- **THEN** the summary shows "Main" as the collection group, marked as a default

#### Scenario: Several groups

- **WHEN** a shop has the groups "Main" and "Brands" and staff ask for a root collection without naming a group
- **THEN** the tool refuses it, listing "Main" and "Brands" with their IDs, and the assistant asks which one to use

#### Scenario: Group conflicts with the parent

- **WHEN** a request names the parent "Women", which is in the group "Main", and the group "Brands"
- **THEN** the tool refuses it, saying the new collections go into the parent's group

### Requirement: Names and attribute texts are given in every shop language

Each new collection SHALL have a name and every required text attribute, and MAY have optional text attributes, each with a value for every shop language. A text missing a shop language SHALL be refused, naming the missing languages so the assistant translates. A language the shop does not have SHALL be refused. A name SHALL be at most 255 characters.

#### Scenario: Missing translation

- **WHEN** a shop has Hungarian and Romanian and a subcollection's name is given only in Hungarian
- **THEN** the tool refuses it, naming the subcollection and Romanian as missing, and no summary is shown for approval

#### Scenario: Stored per language

- **WHEN** staff approve a collection with a Hungarian and a Romanian name
- **THEN** the collection's name is stored with one value per language, as the admin stores it

### Requirement: Texts are written in their own language

The tool SHALL tell the assistant to write each text in the language of its code, whatever language the staff member wrote in. The staff member's wording SHALL go only under the language it is written in. The assistant SHALL translate it into every other shop language, the default one included.

#### Scenario: Staff write in a language other than the default

- **WHEN** a shop has English (default) and Hungarian and staff write the request in Hungarian
- **THEN** the assistant gives the Hungarian wording as the Hungarian name and its English translation as the English name, never the Hungarian wording as the English name

### Requirement: Optional attributes are written only when asked for

The tool SHALL tell the assistant to give an optional attribute, such as the description, only when the staff member asks for it, worded from what the staff member said. A rich text attribute SHALL accept paragraphs, bold, italic, lists and links. It SHALL be stored as the admin's rich text editor stores it, with raw HTML escaped and unsafe links removed.

#### Scenario: Description asked for

- **WHEN** staff ask for a "Gifts" collection "with a short description about gift ideas for every occasion" and approve the summary
- **THEN** the collection is stored with that description in every shop language, shown on its storefront page

#### Scenario: No description asked for

- **WHEN** staff ask only for a "Gifts" collection
- **THEN** the summary shows no description, and the collection is created without one

### Requirement: Only the shop's text attributes can be filled

The tool SHALL read the shop's collection attributes and fill, by handle, only those that are translatable texts. A request SHALL be refused, listing the attributes the tool can fill, when it gives:
- an attribute the shop's collections do not have;
- an attribute that is not a translatable text;
- the name as an attribute.

#### Scenario: Shop without a collection description

- **WHEN** the shop's collections have no description attribute and the request gives a description
- **THEN** the tool refuses it, listing the attributes it can fill, and the assistant leaves the description out

#### Scenario: Toggle attribute

- **WHEN** a request gives a value for the "Fixed URL" toggle
- **THEN** the tool refuses it, saying it can fill only text attributes

### Requirement: Required text attributes are filled for every new collection

Every translatable text attribute the shop marks required SHALL be given for every new collection, in every shop language, as the collection's edit page requires it. A request missing one SHALL be refused, naming the collection and the attribute. The tool SHALL tell the assistant which attributes are required, and to word them from the collection's name and what the staff member said.

#### Scenario: Heading and SEO texts written

- **WHEN** a shop's collections have the required attributes heading, SEO title, SEO description and SEO keywords, and staff ask for a "Gifts" collection without mentioning them
- **THEN** the assistant writes all four in every shop language, the summary shows them, and the approved collection is stored with them

#### Scenario: Required attribute missing

- **WHEN** a request for two new collections gives the heading only for the first
- **THEN** the tool refuses it, naming the second collection and the heading

### Requirement: Attribute texts keep the attribute's limits

Every name and attribute text SHALL pass its attribute's validation rules in every shop language, as the collection's edit page validates them, with lengths counted in characters. The tool SHALL tell the assistant each attribute's limits up front. A text that breaks them SHALL be refused, naming the collection, the attribute and the language. For a length rule, the refusal SHALL also give the text's length and the limit, so the assistant rewrites the text.

#### Scenario: SEO title too long

- **WHEN** the SEO title attribute has the rules `min:30|max:60` and the request gives a 72-character Hungarian SEO title
- **THEN** the tool refuses it, naming the collection, the SEO title, Hungarian, 72 characters and the 60-character limit, and the assistant shortens it

#### Scenario: SEO description too short

- **WHEN** the SEO description attribute has the rules `min:120|max:155` and the request gives a 90-character Romanian SEO description
- **THEN** the tool refuses it with 90 characters and the 120-character minimum, and the assistant extends it

#### Scenario: Accented letters

- **WHEN** a Romanian SEO title of 60 characters contains accented letters
- **THEN** it passes the `max:60` rule

#### Scenario: Limits shown to the assistant

- **WHEN** the shop's SEO title has the rules `min:30|max:60`
- **THEN** the tool description gives the SEO title as required, with 30–60 characters

### Requirement: Other attribute types stay empty

Attributes that are not translatable texts, such as toggles, numbers, lists and media, SHALL stay as they are for a collection created in the admin.

#### Scenario: Fixed URL toggle

- **WHEN** a shop's collections have the "Fixed URL" toggle and staff approve a new collection
- **THEN** the toggle is left as for a collection created in the admin tree

### Requirement: Texts are worded, facts are not invented

The tool SHALL tell the assistant that it may word names, headings, SEO texts and requested descriptions from the names and what the staff member said. The assistant SHALL NOT invent facts such as prices, discounts, codes or dates, and SHALL ask the staff member for them instead. The tool SHALL also tell the assistant to write each attribute for its own purpose, as the attribute's help text describes, and not to repeat the collection's name in it.

#### Scenario: Sale collection

- **WHEN** staff ask for a "Winter sale" collection without naming a discount
- **THEN** its texts mention no discount amount, code or end date

#### Scenario: Heading of its own

- **WHEN** a shop's collections have a heading attribute and staff ask for an "Electronics" collection
- **THEN** the assistant writes a heading of its own, such as "Electronics for work and play", not "Electronics" again

### Requirement: The tree is well formed

Every new collection SHALL be numbered by its place in the tree, and each subcollection's parent number SHALL be among the new collections. Two new collections with the same parent SHALL NOT have the same name in any language. Each problem SHALL be refused, and all problems of a request SHALL be reported together.

#### Scenario: Subcollection without its parent

- **WHEN** a request gives a subcollection numbered 2.1 but no collection numbered 2
- **THEN** the tool refuses it, saying collection 2.1 has no parent 2 in the request

#### Scenario: Duplicate sibling names

- **WHEN** a request gives two subcollections named "Shirts" under the same new collection
- **THEN** the tool refuses it, naming the duplicate

#### Scenario: Several problems

- **WHEN** a request has a subcollection without its parent and a name missing a translation
- **THEN** one refusal names both problems

### Requirement: The staff member approves a summary of exactly what will be created

For a valid request, the chat SHALL show a summary with Approve and Reject. It SHALL show the parent or the collection group, the storefront settings with defaults marked, and every new collection in tree order with its name and every given attribute text in every shop language, each labelled with the attribute's name. The summary SHALL be built from the validated request, and nothing SHALL be written before approval.

#### Scenario: Valid request

- **WHEN** staff ask for "Men" with "Shirts" and "Trousers" in a shop with Hungarian (default) and Romanian
- **THEN** the chat shows a summary with both languages of the three names in tree order, the collection group, and the default visibility, availability period and header setting marked as defaults, with Approve and Reject, and no collection exists yet

### Requirement: Only an approved request creates collections

The tool SHALL create collections only after the staff member approves the summary, and SHALL create exactly what the summary showed. Rejecting the summary, or sending a new message instead of a decision, SHALL create nothing from that summary.

#### Scenario: Approved

- **WHEN** staff click Approve on a summary for a collection with two subcollections
- **THEN** the three collections are created exactly as summarized, the subcollections under their parent

#### Scenario: Rejected

- **WHEN** staff click Reject on a summary
- **THEN** no collection is created, and the assistant is told the request was rejected

#### Scenario: Changed request

- **WHEN** staff answer a summary with "add Belts as well" instead of approving it
- **THEN** nothing is created from the first summary, and a new summary that includes "Belts" needs approval

### Requirement: An approval does not cover changed data

If the summary would be different when it is approved, or the request no longer passes validation, the tool SHALL write nothing. It SHALL return the reason or the new summary, so that a new summary can be approved.

#### Scenario: Name taken before approval

- **WHEN** a summary was shown without notes, someone then creates a collection with the same name under the same parent, and staff approve the summary
- **THEN** no collection is created, and the tool returns the new summary with the note about the existing collection

#### Scenario: Parent deleted before approval

- **WHEN** the parent collection is deleted after the summary was shown and staff then approve it
- **THEN** no collection is created, and the tool says the parent no longer matches

#### Scenario: End passed before approval

- **WHEN** a summary with an end date was shown and staff approve it after that date
- **THEN** no collection is created, and the tool says the end must be after the start or has already passed

### Requirement: One approved request creates its collections at most once

An approved request SHALL create its collections at most once, even if its execution is retried.

#### Scenario: Execution retried

- **WHEN** the approved request is executed a second time, for example by a retried job
- **THEN** no further collection is created, and the result names the collections created the first time

### Requirement: Creation is all-or-nothing

The tool SHALL write every collection of a request, its storefront settings and the `created` audit entry atomically. If saving fails, nothing SHALL be written, and the tool SHALL return a message saying no collection was created.

#### Scenario: Failure while saving

- **WHEN** writing the `created` audit entry fails after the collections were written
- **THEN** no collection of the request remains, and the assistant reports that nothing was created

### Requirement: Visibility defaults to that of an admin-created collection

When the request does not say otherwise, a new collection SHALL get the channels and customer groups of a collection created in the admin, from now with no end. With visibility turned off, every new collection SHALL be disabled in every channel. The summary SHALL name the channels and customer groups that will show the collections.

#### Scenario: Default visibility

- **WHEN** staff approve a new collection in a shop whose default channel is "Webstore" and default customer group "Retail"
- **THEN** the summary showed "Webstore" and "Retail" marked as defaults, and the collection is enabled in "Webstore" and visible to "Retail" from now on

#### Scenario: Created hidden

- **WHEN** staff ask for new collections "not visible yet" and approve the summary
- **THEN** the collections are disabled in every channel, the storefront does not show them, and staff can enable them on the Availability page

### Requirement: The request can set when the new collections are available

The request SHALL be able to give a start and an end of the new collections' availability. The tool SHALL set them as the start and end dates of every channel and customer group that shows the collections, as the admin's Availability page stores them. When the request gives no start, the collections SHALL be available from when they are created; when it gives no end, they SHALL have no end. The summary SHALL show the exact start and end, marked when they are defaults.

#### Scenario: Default period

- **WHEN** staff ask for a new collection without saying when it is available, and approve the summary
- **THEN** the summary showed the start as when created and no end, both marked as defaults, and the collection is available in the default channel and for the default customer group from its creation, with no end

#### Scenario: Available from tomorrow

- **WHEN** on 2026-12-18 staff ask for collections "available from tomorrow" and approve the summary
- **THEN** the summary showed the start 2026-12-19 00:00 in the shop's timezone and no end, the default channel and customer group of every new collection start then, and the storefront does not show the collections before 2026-12-19

#### Scenario: Available for one week

- **WHEN** on 2026-12-18 staff ask for a collection "available for one week from tomorrow" and approve the summary
- **THEN** the summary showed the start 2026-12-19 00:00 and the end 2026-12-25 23:59:59, and the storefront shows the collection only in that period

### Requirement: Availability dates are exact dates in the shop's timezone

Dates SHALL be in the shop's timezone: a date without a time SHALL start at the beginning of that day, or end at the end of that day. The tool SHALL tell the assistant today's date, so the assistant turns the staff member's relative dates, such as "from tomorrow" or "for one week", into exact ones. A date the tool cannot read, an end that is not after the start, an end that has already passed, and dates for collections created hidden SHALL be refused.

#### Scenario: Today's date given to the assistant

- **WHEN** the tool is described to the assistant on 2026-12-18 in a shop with the timezone Europe/Bucharest
- **THEN** the description names Europe/Bucharest and gives today as 2026-12-18 with its weekday

#### Scenario: End before the start

- **WHEN** a request gives an end that is not after its start
- **THEN** the tool refuses it, naming both dates, and no summary is shown for approval

#### Scenario: Dates for hidden collections

- **WHEN** staff ask for collections "not visible yet" and also give a start date
- **THEN** the tool refuses it, saying hidden collections have no availability dates, and the assistant asks the staff member whether the collections should be hidden or available from that date

### Requirement: Header menu display defaults to on

When the request does not say otherwise, every new collection SHALL have **Display in header** on for every customer group, as an admin-created collection has. When the request turns it off, it SHALL be off for every customer group of every new collection. The summary SHALL show the setting, marked when it is the default.

#### Scenario: Kept out of the menu

- **WHEN** staff ask for collections that "should not appear in the menu" and approve the summary
- **THEN** the collections have **Display in header** off for every customer group, and the storefront header menu does not show them

#### Scenario: Default display in header

- **WHEN** staff approve a new root collection of the storefront's header group without mentioning the menu
- **THEN** the collection has **Display in header** on, and the storefront header menu shows it on the next page load

### Requirement: Storefront menu caches are cleared after creation

After the collections are committed, the storefront SHALL show them on the next page load their visibility allows, without waiting for a cache to expire. A page rendered while they are being saved SHALL NOT keep the old header menu.

#### Scenario: Menu cached during the save

- **WHEN** the storefront renders and caches its header menu while the tool's transaction is still open
- **THEN** the cached menu is dropped once the transaction commits, and the next page shows the new collection

### Requirement: The summary notes existing collections with the same name

When a collection under the same parent, or at the root of the same group, already has a new collection's name in any shop language, the summary SHALL note that collection by path and ID. The note SHALL NOT prevent approval, and the tool SHALL tell the assistant to point it out to the staff member.

#### Scenario: Name already used

- **WHEN** "Women > Sale" (id:15) exists and staff ask to add "Sale" under "Women"
- **THEN** the summary notes that "Women > Sale" (id:15) already has this name, and staff can still approve the new collection

### Requirement: The tool only creates new collections

The tool SHALL only create new collections. It SHALL NOT change, move or delete an existing collection, other than adding the new collections under it.

#### Scenario: Request to rename an existing collection

- **WHEN** staff ask the assistant to rename an existing collection
- **THEN** no tool offers a way to change it, and the existing collection is unchanged

#### Scenario: Request to fill an existing collection's SEO texts

- **WHEN** staff ask the assistant to write the SEO texts of an existing collection
- **THEN** no tool offers a way to change it, and the assistant says this is done on the collection's edit page

### Requirement: The result links the new collections

The tool result SHALL list every created collection with its path, ID and admin edit URL.

#### Scenario: Result lists the tree

- **WHEN** a collection with two subcollections is created
- **THEN** the result lists the three collections with their paths, IDs and admin edit URLs

### Requirement: Every attempt is logged

The system SHALL write an `ai-assistant` activity log entry every time the tool is called, refused calls included, as for the discount and content tools. The entry SHALL hold the staff member as causer, their latest chat message, the conversation and tool call IDs, the tool name, the arguments, the outcome, and the summary or message returned to the assistant. A `created` entry's subject SHALL be the first new top-level collection.

#### Scenario: Outcomes

- **WHEN** calls are shown for approval, are approved and create the collections, are refused as invalid, lack permission, or fail while saving
- **THEN** their entries record the outcome `requested`, `created`, `invalid`, `denied` or `failed` respectively

#### Scenario: Successful creation

- **WHEN** a collection with subcollections is created after approval
- **THEN** an `ai-assistant` activity entry exists with the staff member as causer, the top-level collection as subject, the tool `create_collections`, outcome `created`, the chat message, tool call ID and arguments in its properties, and every created collection's ID in its result

### Requirement: The admin marks collections the assistant created

Every collection the tool creates SHALL be marked as created by the assistant. The admin SHALL show an "AI" badge for marked collections next to their name in the collection group's tree and on their edit page. Collections created in any other way SHALL show no badge, and editing or moving a collection SHALL keep its mark.

#### Scenario: Badge in the tree

- **WHEN** one root collection was created by the assistant and another in the admin
- **THEN** the collection group's tree shows the AI badge next to the first and no badge next to the second

#### Scenario: Badge on the edit page

- **WHEN** staff open the edit page of a subcollection the assistant created
- **THEN** the page shows the AI badge
