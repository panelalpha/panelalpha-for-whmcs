# Configurable options

Configurable options let a client choose part of their hosting on the order form, for example the number of sites or the server location. The module can create them for you from the PanelAlpha plan of the product.

## Generate the options

1. Open the product, then the **Module Settings** tab.
2. In **Configurable Options**, select **Generate Configurable Options**.

The module creates a configurable option group named `Configurable Options for <product name> product`, links it to the product, and adds one option for each value the PanelAlpha plan allows clients to change. Only those values appear. Selecting the button again updates the existing options instead of creating copies.

The button only creates the options. It does not set prices.

## Set the prices

1. Go to **System Settings → Configurable Options**.
2. Open the group named `Configurable Options for <product name> product`.
3. Set the price of each option for each billing cycle, as for any WHMCS configurable option.

## Options the module can create

Which of these you get depends on the plan.

| Area | Options |
|---|---|
| Location | Location (server or region) |
| Resources | Number of Sites, Space Quota, Disk Space Limit, Memory Limit, CPU Limit, MySQL Databases Limit, FTP Accounts Limit, SFTP Accounts Limit, Addon Domains Limit, Subdomains Limit, Inodes Limit, Bandwidth Limit |
| Performance | PHP Workers, PHP Memory Limit, Burst Up PHP Workers, PHP-FPM Pool Settings, LiteSpeed Settings, Redis Cache |
| Access and network | SSH Access, Dedicated IPv4, Dedicated IPv6, Read Rate Limit, Write Rate Limit |
| Plan and package | WHM Package, Package, Hosting Plan |

When the plan places new accounts on a server of its server group (a random server, the server with the fewest accounts, or the server with the lowest load), the **Location** option lists the servers of that group. A plan with a specific server, or with no server group, gets no **Location** option, and a location chosen for such a plan is ignored: the plan's rule picks the server. For the other plans, when a client chooses a location, the service is created on that server instead of the server the plan's rule would pick. If you change the plan's server group, select **Generate Configurable Options** again to update the list. Servers that are no longer in the group are hidden, not deleted.

A number option (such as Number of Sites) is a field where the client types a whole number. A yes/no option (such as SSH Access) is a checkbox. The others are drop-down lists.

## Show the location on the order form

For a product with a WP Cloud plan, the **Show Location On Order Form** button creates a drop-down custom field named **Location** on the product. The module reads the locations (datacenters) from the PanelAlpha server of the plan and lists them as the options of the field. The field is required and shown on the order form.

If you select the button again and the field already has real options, the module keeps it as it is. It does not overwrite options you changed.

Earlier module versions could create the field with empty options. To repair such a field, select the button again. The module fills the empty field with the locations of the server. Other settings of the field stay the same.

If the module cannot read the locations, it shows an error. See [Troubleshooting](../04-troubleshooting/common-problems.md).

## Number of sites and trials

If the product has a **Number of Sites** option, also look at **Automatically set number of sites** in the product settings. See [Trial upgrades](trial-upgrades.md).
