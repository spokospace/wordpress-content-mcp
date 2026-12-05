# qa-screenshots: before-editor → after-editor

Limit outside FOCUS: 0.1% of compared pixels.

| page | width | height | FOCUS | changed outside FOCUS | verdict |
|---|---|---|---|---|---|
| wp-admin_edit_php-hff080a48 | 1440 | 900 | no FOCUS | 1.599% | CHANGED OUTSIDE FOCUS |
| wp-admin_edit_php-hff080a48 | 375 | 900 → 961 | no FOCUS | 12.003% | CHANGED OUTSIDE FOCUS |
| wp-admin_edit_php-hff080a48 | 768 | 900 | no FOCUS | 3.037% | CHANGED OUTSIDE FOCUS |

| page | axe rules before | after | new or worse |
|---|---|---|---|
| /wp-admin/edit.php?page=spoko-content-review | 0 | 0 | none |

Result: 3 finding(s), look at the diff-before-editor-after-editor-*.png images.
