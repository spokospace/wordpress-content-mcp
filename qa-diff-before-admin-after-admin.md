# qa-screenshots: before-admin → after-admin

Limit outside FOCUS: 0.1% of compared pixels.

| page | width | height | FOCUS | changed outside FOCUS | verdict |
|---|---|---|---|---|---|
| wp-admin_edit_php-hff080a48 | 1440 | 900 | no FOCUS | 1.675% | CHANGED OUTSIDE FOCUS |
| wp-admin_edit_php-hff080a48 | 375 | 900 → 961 | no FOCUS | 12.216% | CHANGED OUTSIDE FOCUS |
| wp-admin_edit_php-hff080a48 | 768 | 900 | no FOCUS | 3.178% | CHANGED OUTSIDE FOCUS |
| wp-admin_options-general_php-hbcfd8d37 | 1440 | 3629 → 1892 | no FOCUS | 50.117% | CHANGED OUTSIDE FOCUS |
| wp-admin_options-general_php-hbcfd8d37 | 375 | 5081 → 2931 | no FOCUS | 47.998% | CHANGED OUTSIDE FOCUS |
| wp-admin_options-general_php-hbcfd8d37 | 768 | 3833 → 2196 | no FOCUS | 46.633% | CHANGED OUTSIDE FOCUS |

| page | axe rules before | after | new or worse |
|---|---|---|---|
| /wp-admin/options-general.php?page=spoko-content-mcp | 0 | 0 | none |
| /wp-admin/options-general.php?page=spoko-content-mcp&tab=tools | 0 | 0 | none |
| /wp-admin/options-general.php?page=spoko-content-mcp&tab=accounts | 0 | 0 | none |
| /wp-admin/options-general.php?page=spoko-content-mcp&tab=connection | 0 | 0 | none |
| /wp-admin/edit.php?page=spoko-content-review | 0 | 0 | none |

Result: 6 finding(s), look at the diff-before-admin-after-admin-*.png images.
