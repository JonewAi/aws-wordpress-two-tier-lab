# Build Guide: Two-Tier WordPress on AWS

## Overview

You will build one VPC with two subnets, a web host (Apache + PHP + WordPress) and a database host (MariaDB), each with its own security group, static private IP and Elastic IP. This guide covers the 60% Linux System Setup part of the project and follows the v7 handout wherever the two disagree.

### Planned values

Every command below uses these values. Change them everywhere if you pick different ones.

| Item | Value used in this guide |
| --- | --- |
| Region | us-east-1 (Learner Lab default) |
| VPC CIDR | 10.0.0.0/16 |
| Web subnet | 10.0.1.0/24 |
| DB subnet | 10.0.2.0/24 |
| Web host private IP | 10.0.1.10 |
| DB host private IP | 10.0.2.10 |
| Web host hostname | web01 |
| DB host hostname | db01 |
| Admin Linux user | joel |
| Timezone | America/New\_York (Columbus, OH) |
| WordPress DB name | wordpress |
| WordPress DB user | wpuser |
| Your public IP for web traffic | YOUR.IP.ADD.RESS/32 |
| AMI | Amazon Linux 2023 (AL2 reaches end of life mid-2026) |

### How the pieces connect

- Internet → SSH (22) → both hosts, from anywhere, through each host's own security group.
- Your one /32 → HTTP (80) → web host only.
- Web host → MySQL (3306) → DB host, over private IPs inside the VPC. Nothing else reaches 3306.
- Both subnets route 0.0.0.0/0 to the internet gateway, because both hosts need SSH from anywhere and package downloads. Segmentation comes from separate subnets plus separate security groups.

## Start here: from the EC2 Instances page

If your lab opens on EC2 → Instances, that is fine. The networking has to exist before you launch, so leave that page for a few minutes:

1. Click the search bar at the very top of the console, type `VPC`, and open **VPC**. Do Part 1 there.
2. When Part 1 is done, search `EC2` the same way, click **Instances** in the left menu, and you are back where you started. Do Part 2 from there.

Already built the VPC, subnets and security groups? Stay on the Instances page and go straight to Part 2. Already launched instances without the static private IPs? Terminate them and relaunch with Part 2, because a primary private IP cannot be changed after launch.

## Screenshots to take as you go

The handout does not require screenshots, but they give you graphics for the paper and a backup if the live demo fails. Take one at each point:

- [ ] Part 1 step 3: `wp-vpc` in Your VPCs, with DNS hostnames enabled
- [ ] Part 1 step 4: both subnets with their CIDRs
- [ ] Part 1 step 6: the route table's Routes tab and Subnet associations tab
- [ ] Part 1 steps 7 and 8: inbound rules of `web-sg` and of `db-sg`
- [ ] Part 1 end: VPC → `wp-vpc` → Resource map
- [ ] Part 2 step 10: Elastic IPs page showing both associated
- [ ] Part 2 end: Instances list showing both running with their private IPs
- [ ] Part 3: `timedatectl` and `id joel` output on each host
- [ ] Part 4.4: `mysql_secure_installation` answers
- [ ] Part 4.6: user list and `SHOW GRANTS` output
- [ ] Part 5.4: the edited DB lines in `wp-config.php` (hide the password)
- [ ] Part 5.5: `ls -l /var/www/html` permissions
- [ ] Part 5.7: the WordPress Welcome page, then the finished site
- [ ] Part 6: the terminal output of each check

## Part 1: AWS networking

All of Part 1 happens in the AWS console of your Learner Lab. Start the lab, open the console, and confirm the region in the top right matches your planned value.

1. **Find your public IP.** On the computer you will test the website from, open https://checkip.amazonaws.com in a new tab. Write down the number it shows (for example `203.0.113.25`). You need it in step 7.
2. **Open the VPC console.** Click the search bar at the top of the AWS console, type `VPC`, and click **VPC** in the results. In the left menu, under "Virtual private cloud", click **Your VPCs**. You will see one VPC already there: that is AWS's default VPC. Leave it alone.
3. **Create the VPC.**
   1. Click the orange **Create VPC** button (top right).
   2. Under "Resources to create", choose **VPC only** (not "VPC and more").
   3. Name tag: `wp-vpc`.
   4. IPv4 CIDR block: leave "IPv4 CIDR manual input" selected and type `10.0.0.0/16`.
   5. IPv6 CIDR block: **No IPv6 CIDR block**. Tenancy: **Default**.
   6. Click **Create VPC** (bottom right). You land on the new VPC's page.
   7. Click **Actions** (top right) → **Edit VPC settings**. Tick **Enable DNS hostnames** ("Enable DNS resolution" should already be ticked). Click **Save**.
4. **Create the two subnets.**
   1. In the left menu, click **Subnets**, then the orange **Create subnet** button.
   2. VPC ID: open the dropdown and pick `wp-vpc`.
   3. Under "Subnet 1 of 1": Subnet name `web-subnet`, Availability Zone **US East (N. Virginia) / us-east-1a**, IPv4 subnet CIDR block `10.0.1.0/24`.
   4. Scroll down, click **Add new subnet**, and fill in: Subnet name `db-subnet`, Availability Zone **us-east-1a**, IPv4 subnet CIDR block `10.0.2.0/24`.
   5. Click **Create subnet** (bottom right). You should see both subnets listed with State "Available".
5. **Create and attach the internet gateway.**
   1. In the left menu, click **Internet gateways**, then **Create internet gateway**.
   2. Name tag: `wp-igw`. Click **Create internet gateway**.
   3. A green banner appears. Click **Attach to a VPC** in the banner (or **Actions → Attach to VPC**).
   4. Pick `wp-vpc` from the dropdown and click **Attach internet gateway**. State changes to "Attached".
6. **Create the route table.**
   1. In the left menu, click **Route tables**, then **Create route table**.
   2. Name: `wp-public-rt`. VPC: `wp-vpc`. Click **Create route table**.
   3. On its page, open the **Routes** tab → **Edit routes** → **Add route**. Destination: `0.0.0.0/0`. Target: choose **Internet Gateway**, then pick `wp-igw`. Click **Save changes**. The existing `10.0.0.0/16 local` route stays: it is what lets the two hosts talk privately.
   4. Open the **Subnet associations** tab → under "Explicit subnet associations" click **Edit subnet associations** → tick both `web-subnet` and `db-subnet` → **Save associations**.
   5. One shared public route table is the simplest setup that meets the handout. A private DB subnet would need a NAT gateway, which costs lab credit and blocks the required "SSH from any IP" to the DB host.
7. **Create the web security group.**
   1. In the left menu, under "Security", click **Security groups**, then **Create security group**.
   2. Security group name: `web-sg`. Description: `Web host`. VPC: clear the default and pick `wp-vpc`.
   3. Under "Inbound rules", click **Add rule**: Type **SSH**, Source **Anywhere-IPv4** (`0.0.0.0/0`).
   4. Click **Add rule** again: Type **HTTP**, Source **Custom**, and type your IP from step 1 followed by `/32` (for example `203.0.113.25/32`).
   5. Leave "Outbound rules" as they are (All traffic). Click **Create security group**.
8. **Create the database security group.**
   1. Go back to **Security groups** → **Create security group**.
   2. Name: `db-sg`. Description: `Database host`. VPC: `wp-vpc`.
   3. **Add rule**: Type **SSH**, Source **Anywhere-IPv4**.
   4. **Add rule**: Type **MYSQL/Aurora** (port 3306 fills in), Source **Custom**, then click in the box and pick `web-sg` from the list (it starts with `sg-`).
   5. Click **Create security group**.
   6. The 3306 rule is internal VPC traffic, not Internet ingress, so it stays within the handout's rule. Using `web-sg` as the source instead of an IP is one of your defense-in-depth layers.
9. **Allocate two Elastic IPs** (do this right before Part 2, since unattached ones use a little lab credit).
   1. In the left menu, click **Elastic IPs**, then **Allocate Elastic IP address** → **Allocate**.
   2. Select the new address → **Actions → Manage tags** → **Add new tag**: Key `Name`, Value `db-eip` → **Save**.
   3. Repeat for a second address named `web-eip`. You attach them to the instances in Part 2 step 10.

Take a screenshot of the VPC resource map, both security groups' inbound rules and the Elastic IP list. They are useful for your paper's graphics and for the live demo.

## Part 2: Launch the two instances

You will launch two separate instances, one at a time, by going through the Launch instances screen twice. Do the database host (db01) first, then the web host (web01). Only these four fields differ between the two runs: Name (db01 / web01), Subnet (db-subnet / web-subnet), Security group (db-sg / web-sg) and Primary IP (10.0.2.10 / 10.0.1.10). Everything else is the same.

1. **Get the SSH key.** In the Learner Lab page (where you clicked Start Lab), click **AWS Details** → next to "SSH key" click **Download PEM**. Save `labsuser.pem` somewhere you can find it, such as your Downloads folder.
2. **Open EC2.** In the AWS console search bar, type `EC2` and click **EC2**. In the left menu click **Instances**, then the orange **Launch instances** button (top right).
3. **Name and AMI.** Name: `db01`. Under "Application and OS Images", click **Amazon Linux** and make sure the dropdown says **Amazon Linux 2023 AMI** (64-bit x86).
4. **Instance type.** Pick `t2.micro` (or `t3.micro` if t2 is not offered).
5. **Key pair.** In the "Key pair (login)" dropdown, pick **vockey**. This matches `labsuser.pem`.
6. **Network settings.** Click the **Edit** button at the top right of the "Network settings" box, then:
   1. VPC: pick `wp-vpc`.
   2. Subnet: pick `db-subnet`.
   3. Auto-assign public IP: **Disable** (the Elastic IP replaces it).
   4. Firewall (security groups): click **Select existing security group**, then pick only `db-sg` in the dropdown. If any other group appears, click its X to remove it.
   5. Scroll down and click **Advanced network configuration** to expand it. In **Primary IP**, type `10.0.2.10`. This is what makes the private IP static.
7. **Storage.** Leave the default (8 GiB gp3). Click the orange **Launch instance** button on the right. Then click **View all instances**.
8. **Repeat for the web host.** Click **Launch instances** again and do steps 3 to 7 with these changes: Name `web01`, Subnet `web-subnet`, security group only `web-sg`, Primary IP `10.0.1.10`.
9. **Wait for both to start.** On the Instances page, click the refresh button until both show Instance state **Running** and Status check **2/2 checks passed** (a few minutes).
10. **Attach the Elastic IPs.** Go to VPC (or EC2) → **Elastic IPs** in the left menu. Tick `db-eip` → **Actions → Associate Elastic IP address** → Resource type **Instance** → Instance: pick `db01` → Private IP: pick `10.0.2.10` → **Associate**. Do the same for `web-eip` with `web01` and `10.0.1.10`.
11. **Note the public IPs.** On the Elastic IPs page, write down which address belongs to db01 and which to web01. You connect to them below as `<db-eip>` and `<web-eip>`.

**If you see "Please specify a security group ID" and "not authorized to perform ec2:GetSecurityGroupsForVpc"** in step 6: this is a Learner Lab permission limit, not a mistake. First fill in the Primary IP under Advanced network configuration, pick the security group in that section's Security groups field too, and try Launch. If it is still blocked, remove the security group, launch with the VPC default, then on the Instances page tick the instance → **Actions → Security → Change security groups** → remove the default group, add `db-sg` (or `web-sg`) → **Save**. Each instance must end with only its own group.

The private IP never changes because AWS binds it to the network interface; DHCP always hands back the same address. The Elastic IP stays the same across stop/start, which satisfies "static IP addressing for both private and public access".

**Connect** from your computer (Linux/macOS terminal, or Windows PowerShell):

```bash
chmod 400 labsuser.pem
ssh -i labsuser.pem ec2-user@<db-eip>
ssh -i labsuser.pem ec2-user@<web-eip>
```

**On Windows PowerShell** (`chmod` does not exist there), use this instead:

```
cd $HOME\Downloads
dir labsuser.pem
icacls .\labsuser.pem /inheritance:r
icacls .\labsuser.pem /grant:r "$($env:USERNAME):(R)"
ssh -i .\labsuser.pem ec2-user@<db-eip>
```

Type `yes` at the first-connection question. You are in when the prompt shows `[ec2-user@... ~]$`. Use a second PowerShell tab for web01.

**Check private connectivity** from web01. Security groups do not allow ping between the hosts, so test the port you actually opened (after Part 4 is done):

```bash
# on web01, after MariaDB is running on db01
timeout 3 bash -c '</dev/tcp/10.0.2.10/3306' && echo "3306 open"
```

## Part 3: Base OS setup (run on both hosts)

Run every block below on db01 and again on web01, changing only the hostname. Use a password manager to generate passwords of at least 16 characters with mixed case, digits and symbols, and record which password goes where.

### 3.1 Patch once by hand, then turn off automatic updates

Patching once by hand is still good practice; the requirement is that nothing updates on its own afterwards.

```bash
sudo dnf -y upgrade

# Amazon Linux can upgrade packages on first boot through cloud-init. Turn that off:
sudo grep -rn repo_upgrade /etc/cloud/cloud.cfg /etc/cloud/cloud.cfg.d/
echo "repo_upgrade: none" | sudo tee /etc/cloud/cloud.cfg.d/99-disable-auto-update.cfg
sudo chmod 644 /etc/cloud/cloud.cfg.d/99-disable-auto-update.cfg

# dnf-automatic is not installed on AL2023 by default. Make sure no timer exists:
systemctl list-unit-files | grep -Ei 'dnf-automatic|yum-cron' || echo "no auto-update timers"
sudo systemctl disable --now dnf-automatic.timer 2>/dev/null
```

`dnf-makecache.timer` only refreshes package metadata and installs nothing. Leave it, or run `sudo systemctl disable --now dnf-makecache.timer` if your instructor counts it.

### 3.2 Hostname and name resolution

```bash
sudo hostnamectl set-hostname db01      # use web01 on the web host
echo "preserve_hostname: true" | sudo tee /etc/cloud/cloud.cfg.d/99-preserve-hostname.cfg
sudo chmod 644 /etc/cloud/cloud.cfg.d/99-preserve-hostname.cfg

sudo tee -a /etc/hosts <<'EOF'
10.0.1.10   web01
10.0.2.10   db01
EOF
```

The `preserve_hostname` line stops cloud-init from resetting the name at the next boot.

### 3.3 Timezone

```bash
sudo timedatectl set-timezone America/New_York
sudo systemctl enable --now chronyd
timedatectl
```

### 3.4 User accounts and passwords

Create your own admin account instead of working as the shared `ec2-user`. It joins `wheel` so it can use sudo, and it gets a copy of the SSH key.

```bash
sudo useradd -m -c "Joel K" -G wheel joel
sudo passwd joel                       # strong password, needed for sudo

sudo install -d -m 700 -o joel -g joel /home/joel/.ssh
sudo install -m 600 -o joel -g joel /home/ec2-user/.ssh/authorized_keys /home/joel/.ssh/authorized_keys

sudo passwd ec2-user                   # give the default account a strong password too
sudo passwd -S root                    # should say "LK" or "L" (locked); leave root locked
```

Open a **second** terminal and confirm `ssh -i labsuser.pem joel@<eip>` and `sudo -v` both work before you change SSH settings. Then work as `joel` for everything below, so your history lands in one account.

Requiring sudo to ask for a password is a nice extra. AL2023 gives `ec2-user` passwordless sudo through `/etc/sudoers.d/90-cloud-init-users`; leave that alone unless your instructor asks, because it is your way back in if you lock yourself out.

Optional password policy, so weak passwords are refused:

```bash
sudo sed -i 's/^#\? *minlen.*/minlen = 14/' /etc/security/pwquality.conf
grep ^minlen /etc/security/pwquality.conf
```

### 3.5 SSH hardening

```bash
sudo tee /etc/ssh/sshd_config.d/10-hardening.conf <<'EOF'
PermitRootLogin no
PasswordAuthentication no
EOF
sudo chmod 600 /etc/ssh/sshd_config.d/10-hardening.conf
sudo sshd -t && sudo systemctl reload sshd
```

SSH stays key-only, so the open-to-the-world port 22 is not open to password guessing.

### 3.6 Network and boot services

AL2023 brings the interface up with `systemd-networkd`. Confirm it and the other base services start at boot:

```bash
sudo systemctl enable systemd-networkd sshd chronyd
systemctl is-enabled systemd-networkd sshd chronyd
networkctl status
ip -4 addr show
```

### 3.7 SELinux check

```bash
getenforce
```

AL2023 ships SELinux in Permissive mode. If it says Enforcing, Part 5 has an extra command for you.

## Part 4: Database host (db01 only)

MariaDB 10.5 is the MySQL-compatible server that ships with Amazon Linux 2023, which the handout allows as "functionally identical database software". Run all of Part 4 as `joel` on db01.

### 4.1 Keep timestamps in your shell history

The grader will look at your history, so make it easy to read and make sure it is saved.

```bash
echo 'export HISTTIMEFORMAT="%F %T "' >> ~/.bashrc
echo 'export HISTSIZE=10000 HISTFILESIZE=20000' >> ~/.bashrc
source ~/.bashrc
```

Never run `history -c`. Bash writes history at logout, so run `history -a` before you disconnect if you want it saved right away.

### 4.2 Install and start MariaDB

```bash
sudo dnf -y install mariadb105-server
sudo systemctl enable --now mariadb
systemctl is-enabled mariadb
```

### 4.3 Listen only on the private IP

```bash
sudo tee /etc/my.cnf.d/zz-wordpress.cnf <<'EOF'
[mysqld]
bind-address = 10.0.2.10
skip-name-resolve
local-infile = 0
EOF
sudo chown root:root /etc/my.cnf.d/zz-wordpress.cnf
sudo chmod 644 /etc/my.cnf.d/zz-wordpress.cnf
sudo systemctl restart mariadb
sudo ss -tlnp | grep 3306        # expect 10.0.2.10:3306, not 0.0.0.0
```

`skip-name-resolve` makes MariaDB match accounts by IP only, which is what the `wpuser@10.0.1.10` account below relies on.

### 4.4 Secure the installation

```bash
sudo mysql_secure_installation
```

Answer the prompts like this:

| Prompt | Answer |
| --- | --- |
| Enter current password for root | press Enter |
| Switch to unix\_socket authentication | n (root already uses it) |
| Change the root password | Y, then a strong password |
| Remove anonymous users | Y |
| Disallow root login remotely | Y |
| Remove test database | Y |
| Reload privilege tables | Y |

### 4.5 Create the WordPress database and user from the CLI

This follows WordPress's [Creating a database](https://developer.wordpress.org/advanced-administration/before-install/creating-database/) guide, run as one-line commands from bash so every step stays in `~/.bash_history`. `read -s` keeps the password itself out of the history; the history shows `${WPPASS}` instead.

**Paste this in two parts.** Paste the `read -s` line alone, press Enter, type the password and press Enter. Then paste the rest. Pasting everything at once would make the next line the password.

```bash
read -s -p "New wpuser password: " WPPASS; echo

sudo mysql -e "CREATE DATABASE wordpress DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER 'wpuser'@'10.0.1.10' IDENTIFIED BY '${WPPASS}';"
sudo mysql -e "GRANT ALL PRIVILEGES ON wordpress.* TO 'wpuser'@'10.0.1.10';"
sudo mysql -e "FLUSH PRIVILEGES;"

unset WPPASS
history -a
```

The account only exists for host `10.0.1.10` and only has rights on `wordpress.*`, so it cannot log in from anywhere else or touch any other database. `ALL PRIVILEGES` on the one database is what the WordPress guide uses. For a stricter grant, replace it with `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, CREATE TEMPORARY TABLES, LOCK TABLES`.

### 4.6 Check the accounts

```bash
sudo mysql -e "SELECT User, Host, plugin FROM mysql.user;"
sudo mysql -e "SHOW GRANTS FOR 'wpuser'@'10.0.1.10';"
sudo mysql -e "SHOW DATABASES;"
```

Root should appear only with host `localhost`. `wpuser` should appear only with host `10.0.1.10`. The built-in \`mariadb.sys\` and \`mysql\` accounts at \`localhost\` are normal. There should be no `test` database and no blank user.

### 4.7 Defense in depth summary

Remote access to the database is limited by five independent layers. A grader asking "why is this defense in depth" wants to hear these:

1. `db-sg` allows 3306 only from `web-sg`.
2. MariaDB listens only on the private IP.
3. `wpuser` can log in only from `10.0.1.10`.
4. `wpuser` has rights only on the `wordpress` database.
5. Root can log in only locally, through the Unix socket.

Optional sixth layer, a host firewall on db01 (optional, not required):

```bash
sudo dnf -y install firewalld
sudo systemctl enable --now firewalld
sudo firewall-cmd --permanent --add-rich-rule='rule family="ipv4" source address="10.0.1.10/32" port port="3306" protocol="tcp" accept'
sudo firewall-cmd --reload
sudo firewall-cmd --list-all
```

## Part 5: Web host (web01 only)

Run all of Part 5 as `joel` on web01, after Part 4 is finished. Repeat the history settings from 4.1 here too. Never install `mariadb*-server` or `mysql*-server` on this host; the PHP database driver below is a client library, not a server.

### 5.1 Install Apache and PHP

```bash
sudo dnf -y install httpd wget php php-fpm php-mysqlnd php-gd php-mbstring php-xml php-intl
sudo systemctl enable --now httpd php-fpm
systemctl is-enabled httpd php-fpm
```

### 5.2 Confirm Apache is running PHP

On AL2023, Apache runs PHP through PHP-FPM; the package drops `/etc/httpd/conf.d/php.conf`, which hands `.php` files to it. Check that the pieces are loaded:

```bash
httpd -M | grep -Ei 'proxy_fcgi|php'
cat /etc/httpd/conf.d/php.conf | grep -i SetHandler
php -v
```

The handout says "PHP module for Apache". On AL2023 that means `proxy_fcgi` + PHP-FPM; the classic `mod_php` only works if you switch Apache to the prefork MPM. Ask your instructor if they specifically want `mod_php`.

Quick browser test, then remove the file so it doesn't leak server details:

```bash
echo '<?php phpinfo();' | sudo tee /var/www/html/info.php
# browse to http://<web-eip>/info.php from the /32 machine, look for "Server API: FPM/FastCGI"
sudo rm /var/www/html/info.php
```

### 5.3 Download and extract the latest WordPress into the web root

```bash
cd /tmp
wget https://wordpress.org/latest.tar.gz
wget https://wordpress.org/latest.tar.gz.sha1
echo "$(cat latest.tar.gz.sha1)  latest.tar.gz" | sha1sum -c -     # expect: latest.tar.gz: OK
sudo tar -xzf latest.tar.gz -C /var/www/html --strip-components=1
ls /var/www/html                  # wp-admin, wp-content, wp-includes, index.php ...
```

`--strip-components=1` puts the files directly in `/var/www/html` (the Apache base directory) instead of a `wordpress/` subfolder.

### 5.4 Configure WordPress by editing wp-config.php by hand

```bash
cd /var/www/html
sudo cp wp-config-sample.php wp-config.php
curl -s https://api.wordpress.org/secret-key/1.1/salt/     # copy the 8 lines it prints
sudo nano wp-config.php                                     # or: sudo vi wp-config.php
```

Change these lines (use the `wpuser` password from 4.5):

```php
define( 'DB_NAME', 'wordpress' );
define( 'DB_USER', 'wpuser' );
define( 'DB_PASSWORD', 'the-wpuser-password' );
define( 'DB_HOST', '10.0.2.10' );
define( 'DB_CHARSET', 'utf8mb4' );
```

Then delete the eight `define( 'AUTH_KEY', 'put your unique phrase here' );` style lines and paste the eight lines from the `curl` command in their place. Optionally add this line above `/* That's all, stop editing! */` to turn off the in-browser theme/plugin code editor:

```php
define( 'DISALLOW_FILE_EDIT', true );
```

Save and check the syntax:

```bash
php -l /var/www/html/wp-config.php      # expect: No syntax errors detected
```

### 5.5 File ownership and permissions

```bash
sudo chown -R apache:apache /var/www/html
sudo find /var/www/html -type d -exec chmod 755 {} \;
sudo find /var/www/html -type f -exec chmod 644 {} \;
sudo chown root:apache /var/www/html/wp-config.php
sudo chmod 640 /var/www/html/wp-config.php
ls -l /var/www/html/wp-config.php       # -rw-r----- root apache
```

Directories 755 and files 644 is WordPress's own recommendation. `wp-config.php` holds the DB password, so only root can write it and only the `apache` group (which PHP-FPM runs as) can read it. Giving `apache` ownership of the rest lets WordPress update itself; a stricter setup would make it root-owned and give `apache` only `wp-content`.

If `getenforce` said Enforcing in 3.7, also run:

```bash
sudo setsebool -P httpd_can_network_connect_db 1
sudo restorecon -Rv /var/www/html
```

### 5.6 Test the database connection from the web host

This uses PHP instead of a MySQL client, so nothing database-related gets installed on web01.

```bash
read -s -p "wpuser password: " P; echo
P=$P php -r '$m=@new mysqli("10.0.2.10","wpuser",getenv("P"),"wordpress"); echo $m->connect_error ?: "wpuser connected OK\n";'
php -r '$m=@new mysqli("10.0.2.10","root","anything"); echo $m->connect_error, "\n";'   # expect: Access denied / not allowed
unset P
```

### 5.7 Finish the site in the browser

From the computer whose IP is in the /32 rule, browse to `http://<web-eip>/`. Because `wp-config.php` already exists, WordPress skips its database setup screen and goes straight to the "Welcome" page that asks for the site title and admin account. That skipped screen is your proof that you configured it by hand. Give the admin account a strong password and log in.

If you instead see "Let's go!" asking for database details, `wp-config.php` is missing or unreadable; recheck 5.4 and 5.5. "Error establishing a database connection" means a wrong value in `wp-config.php`, the `db-sg` rule, or the `bind-address`.

## Part 6: Rubric verification checklist

Run these before you submit and again right before the live demo. Each row is one requirement from the handout's Linux System Setup section.

| Rubric item | Where | Verification | Expected result |
| --- | --- | --- | --- |
| VPC, subnetting, routing | AWS console | VPC → `wp-vpc` → Resource map | 2 subnets, 1 route table with `0.0.0.0/0 → igw` and `10.0.0.0/16 local` |
| One unique SG per host | AWS console | EC2 → each instance → Security tab | db01 shows only `db-sg`, web01 shows only `web-sg` |
| SSH from any IP, no other Internet ingress | AWS console | Each SG → Inbound rules | `web-sg`: 22 from 0.0.0.0/0, 80 from one /32. `db-sg`: 22 from 0.0.0.0/0, 3306 from `web-sg` only |
| Hosts talk on the private network | web01 | `timeout 3 bash -c '</dev/tcp/10.0.2.10/3306' && echo open` | `open` |
| Static private IP | both | `ip -4 addr show` | 10.0.1.10 on web01, 10.0.2.10 on db01 |
| Static public IP | AWS console | EC2 → Elastic IPs | Two EIPs, each associated with one instance |
| Proper user accounts | both | `id joel; getent group wheel; sudo passwd -S root` | joel in wheel; root locked |
| Secure passwords | both | `sudo passwd -S joel; sudo passwd -S ec2-user; grep ^minlen /etc/security/pwquality.conf` | Both show `PS` (password set); minlen 14 if you set it |
| SSH hardening | both | `sudo sshd -T \| grep -Ei 'permitrootlogin\|passwordauthentication'` | `permitrootlogin no`, `passwordauthentication no` |
| Timezone | both | `timedatectl` | `Time zone: America/New_York`, NTP service active |
| Hostname | both | `hostnamectl --static` | web01 / db01 |
| Network starts at boot | both | `systemctl is-enabled systemd-networkd` | `enabled` |
| Services start at boot | db01 | `systemctl is-enabled mariadb sshd chronyd` | all `enabled` |
| Services start at boot | web01 | `systemctl is-enabled httpd php-fpm sshd chronyd` | all `enabled` |
| Survives a reboot | both | `sudo reboot`, reconnect, rerun the rows above, reload the site | Same results, site loads |
| Automatic updates disabled | both | `cat /etc/cloud/cloud.cfg.d/99-disable-auto-update.cfg; systemctl list-unit-files \| grep -i dnf-automatic` | `repo_upgrade: none`; no dnf-automatic timer |
| File permissions on edited files | both | `ls -l /etc/cloud/cloud.cfg.d/ /etc/ssh/sshd_config.d/ /etc/my.cnf.d/` | root-owned; 644 (sshd drop-in 600) |
| MySQL-compatible DB installed | db01 | `rpm -q mariadb105-server; mysql --version` | Package installed, MariaDB 10.5 |
| DB created from CLI, in history | db01 | `grep -n 'CREATE DATABASE\|CREATE USER\|GRANT' ~/.bash_history` | Your CREATE DATABASE, CREATE USER and GRANT lines |
| DB listens on private IP only | db01 | `sudo ss -tlnp \| grep 3306` | `10.0.2.10:3306` |
| Remote root disabled | db01 | `sudo mysql -e "SELECT User,Host FROM mysql.user WHERE User='root';"` | Only `root@localhost` |
| Remote root disabled | web01 | the root `php -r` test in 5.6 | Access denied / not allowed |
| WP user limited to web host and WP DB | db01 | `sudo mysql -e "SHOW GRANTS FOR 'wpuser'@'10.0.1.10';"` | Grants only on `wordpress`.\* for host 10.0.1.10 |
| No DB server on web host | web01 | `rpm -qa \| grep -Ei 'mariadb\|mysql.*server'` | No output |
| Apache installed | web01 | `httpd -v; systemctl is-active httpd` | Apache 2.4, `active` |
| PHP enabled for Apache | web01 | `httpd -M \| grep proxy_fcgi; systemctl is-active php-fpm` | Module listed, `active` |
| Latest WordPress in web root | web01 | `grep wp_version /var/www/html/wp-includes/version.php` | Matches the version at wordpress.org/download |
| Configured by editing wp-config.php | web01 | `sudo grep -E "DB_(NAME\|USER\|HOST)" /var/www/html/wp-config.php` | wordpress / wpuser / 10.0.2.10 |
| wp-config.php permissions | web01 | `ls -l /var/www/html/wp-config.php` | `-rw-r----- root apache` |
| Web root permissions | web01 | `sudo find /var/www/html \! -user apache -o -type f \! -perm 644 -o -type d \! -perm 755` | Only `wp-config.php` listed |
| Site works | browser on the /32 machine | `http://<web-eip>/` | Your WordPress site loads |
| Site blocked elsewhere | phone on cellular data | `http://<web-eip>/` | Times out |

For the live demo, update the HTTP rule in `web-sg` to the classroom's public IP (check https://checkip.amazonaws.com on the demo machine) before you present. Learner Lab sessions stop the instances when the lab timer ends; the Elastic IPs keep your addresses the same when you start them again.
