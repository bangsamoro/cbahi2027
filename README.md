# CBAHI 2027 – FMS evidence portal

A single-page portal for the **Facility Management and Safety (FMS)** chapter of the CBAHI National Hospital Standards (3rd edition). It lists all 39 FMS standards and their sub-standards (plus the LD standards shared with FMS from the 2026 internal survey), and links each code to the folder that holds its evidence.

## Files

| File | What it is |
| --- | --- |
| `index.html` | The whole app: the evidence portal and the **Manage links** admin view (open `index.html#admin`). No build step, no dependencies besides a Google Fonts stylesheet. |

## Where the links come from

Each standard or sub-standard code (for example `FMS.20.4`) maps to one folder URL. There are two sources:

1. **Built-in `LINKS` object** near the top of the `<script>` in `index.html`. A value of `"#"` means "no link yet". This is the fallback and the only source when the page is opened outside claude.ai.
2. **Link store (claude.ai only).** In the live version hosted as a Claude artifact, the Manage links view saves links to the artifact's database (collection `links`, one document per code: `{ code, url, updatedAt }`). Saved links override the built-in ones. Only `https://` URLs are accepted.

> **Important:** the link store uses `window.claude`, which only exists when the page runs on claude.ai. If you open `index.html` from this repo directly, through GitHub Pages, or on any other host, the page shows a notice and uses the built-in `LINKS` object only; the Manage links view cannot save. To change links for a self-hosted copy, edit the `LINKS` object in `index.html` and commit.

## Viewing it

- Open `index.html` in a browser, or
- Turn on GitHub Pages for this repository (Settings → Pages → deploy from branch `main`, folder `/`) to get a shareable URL.

## Notes on the content

- Standards follow the CBAHI National Hospital Standards, 3rd edition, FMS chapter (ESRs: FMS.9 and FMS.32).
- Sub-standard wording is paraphrased and should be checked against the official CBAHI copy before a survey; FMS.8 and FMS.12 are the most likely to differ.
