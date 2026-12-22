# SPEC-009 — DND Documents Directory

Show custom storage files directly in the directory body. Allow confirmed replacement and deletion of current Dealer Development attachments on editable applications and files uploaded to DND storage. Require separate confirmation for a shared lease attachment because the change affects every linked dealer. Keep completed and closed dealer records, historical lease attachments, and evidence used by submitted records in their owning workflows. Update the original attachment and retire the displaced file after commit.

Center a single upload icon above “Upload file” in the file dropzone, followed by the file selection hint and limits. Use the original filename as the initial display name.

In grid and list views, one click selects an item and double-click or Enter opens it. Right-click or Shift+F10 opens the item's context menu. Offer Rename, Delete and Properties for DND storage, and Properties for read-only workflow items and dealer folders. Rename changes the display title and preserves the original filename. Confirm deletion, reject nonempty folders and remove private file content after commit.

Place Create beside the view switcher on dealer and year pages. Save year-specific storage under the dealer and selected year, including nested folders. Keep the year accessible while it contains storage even if workflow files change.

Pin Region not recorded above the region list when present. The ascending region order is North Luzon, NCR districts 1–4, South Luzon, Visayas, North Mindanao and South Mindanao. Keep dealer lists independently sortable. Use DND storage as the file panel title and show directory saves through the shared success toast.

The DND sidebar opens the Documents Directory for DND staff and System Administrators. The directory provides read-only access to saved workflow documents. Use the Sales Support folder cards, breadcrumbs, search, sorting, and shared grid or list preference. Show Dealer → Year by default. Display dealer names in the folder list and allow searches by reference. Inside a dealer or year folder, show the Dealer Development name, reference and facility ownership header below the filters in the same panel.

List dealer folders by default. A single grouping control at the directory root changes the hierarchy. Company opens Company → Dealer → Year and includes companies without dealers, root storage and legacy folders. Dealer opens Dealer → Year. Region opens Region → Dealer → Year, using the saved lease region and a Region not recorded folder for missing regions. Dealer Status opens Active or Closed → Dealer → Year, using the saved operational status. Search and counts apply to the current folder level. Breadcrumbs keep the selected grouping when navigating back, and icon-only sorting controls have accessible labels.

Use Manila calendar years based on the saved upload date. A dealer with no recorded uploads has an empty folder for the year its record was created. In a year folder, display Dealer Documents, Lease Documents and Project Documents with compact empty states. Search filenames and document names, filter by section, and page through 25 matching files at a time.

Show a muted dealer count on each company, region, status, hub and class folder, including zero. Region includes all system regions and any saved legacy values. Facility Hub and Facility Class group dealers using Dealer Development options and saved values. Dealer rows show the Manila year span from the record creation and its saved document years.

Create offers Folder and File for nested folders and PDF or image uploads. Previously generated documents remain available. Store items in a separate DND area at the selected location. Support search, sorting, grid/list, preview and download. DND staff and System Administrators share access. Validate the parent within its location, prevent duplicate names among siblings and audit creation. Never update workflow files, years, progress or company records through storage actions.

Keep Create Company as a distinct root action requiring Company Name and Registered Corporate Address. Preserve previously created directory folders and company display names.

In the file grid, open a preview from the document icon and offer Open and Download in the file options menu. Show time remaining, expiry today or expired alongside the document details when the saved workflow records an expiry for that file. Use additional document validity, building permit validity and the applicable end date of the signed lease term, including historical signed terms. Do not apply a current version’s dates to a previous file.

Read private uploads from saved Dealer Development records. Include shared lease uploads for the dealers using that lease and signed prior terms in their original upload years. Under Dealer Documents, include current company evidence available through Dealer Development when Permits & Licenses is enabled. Preserve file permissions, shared previews and authorized downloads.

## Saved upload changes

Check the reviewed file revision when replacing or deleting a DND storage upload. If another officer replaced it, preserve the new file and require a fresh review. Dealer evidence changes follow the same approval and lease expiry rules as the dealer editor.

In DND, a successful removal clears the saved attachment and its directory entry. Replacement leaves only the new attachment available for that field. Delete the displaced private file after commit unless another record or a submitted snapshot still uses it. Preserve independent lease terms and audit metadata. Failed validation, unauthorized requests and rolled back changes must preserve the saved file. Row reordering must preserve attachments on surviving rows. Skip missing files and list a shared storage path once per dealer, even if multiple records refer to it.
