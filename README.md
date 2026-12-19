# Two-Tier WordPress on AWS (EC2 + VPC + Linux)

I built a two-tier WordPress site on AWS from scratch for my **Linux** course. The web tier and the database tier run on separate Amazon Linux 2023 servers in their own subnets of a custom VPC. Each server has its own security group, and the database accepts connections only from the web server.

![WordPress dashboard running on web01](screenshots/06-wordpress-dashboard.png)

## Contents

| Path | What it is |
| --- | --- |
| [`docs/build-guide.md`](docs/build-guide.md) | Step-by-step build guide: networking, instances, OS setup, MariaDB, Apache/PHP, WordPress, verification checklist |
| [`docs/research-paper.pdf`](docs/research-paper.pdf) | Research paper comparing each technology in the stack with its alternatives |
| [`docs/architecture.png`](docs/architecture.png) | Architecture diagram |
| [`docs/figures/`](docs/figures) | Charts used in the paper |
| [`config/wp-config-db-section.php`](config/wp-config-db-section.php) | The database part of `wp-config.php`, with placeholders |
| [`screenshots/`](screenshots) | Screenshots from the build |

## Architecture

![Architecture: only the web server can reach the database](docs/architecture.png)

| Component | Setting |
| --- | --- |
| Region | us-east-1 |
| VPC | `wp-vpv`, 10.0.0.0/16, internet gateway, one public route table (`wp-public-rt`) |
| Web subnet | 10.0.1.0/24 |
| DB subnet | 10.0.2.0/24 |
| **web01** | 10.0.1.10, Amazon Linux 2023, Apache (httpd) + PHP-FPM, WordPress 7.1.5 in `/var/www/html`, Elastic IP |
| **db01** | 10.0.2.10, Amazon Linux 2023, MariaDB 10.5, Elastic IP |
| `web-sg` | SSH 22 from anywhere, HTTP 80 from one /32 address only |
| `db-sg` | SSH 22 from anywhere, MySQL 3306 **only from `web-sg`** |

### How the traffic flows

- **Browser to web01:** HTTP on port 80, allowed from a single /32 address.
- **web01 to db01:** MySQL on port 3306 over private IPs inside the VPC. Nothing else can reach 3306.
- **Admin to both hosts:** SSH on port 22 with a key pair.

### Database lockdown (defense in depth)

1. `db-sg` allows 3306 only from the web tier's security group.
2. MariaDB listens on the private IP `10.0.2.10`, not on the public interface.
3. Remote root login is disabled: only `root@localhost` exists.
4. The WordPress account is `wpuser@10.0.1.10`, so it can log in only from web01.
5. `wpuser` has rights on the `wordpress` database alone.

## Tech stack

- **Cloud:** AWS EC2, VPC, subnets, route tables, internet gateway, security groups, Elastic IPs
- **OS:** Amazon Linux 2023 (dnf, systemd, SELinux)
- **Web:** Apache httpd with PHP-FPM (`proxy_fcgi`)
- **Database:** MariaDB 10.5 (MySQL compatible)
- **App:** WordPress 7.1.5, configured by hand-editing `wp-config.php`
- **Client:** Windows PowerShell with OpenSSH

## Setup overview

The full commands are in the [build guide](docs/build-guide.md). In short:

1. **Network.** Create the VPC (10.0.0.0/16), two subnets, an internet gateway and a public route table, then associate both subnets with it.
2. **Security groups.** Create `web-sg` (SSH 22 anywhere, HTTP 80 from one /32) and `db-sg` (SSH 22 anywhere, 3306 from `web-sg`).
3. **Instances.** Launch web01 and db01 on Amazon Linux 2023 with fixed private IPs, then give each an Elastic IP.
4. **Base OS.** Set hostnames and the timezone, create an admin user in `wheel`, and keep root locked.
5. **Database (db01).** Install MariaDB 10.5, bind it to the private IP, run `mysql_secure_installation`, then create the `wordpress` database and `wpuser@10.0.1.10` from the command line.
6. **Web (web01).** Install Apache and PHP-FPM, download WordPress into `/var/www/html`, and write `wp-config.php` by hand.
7. **Permissions.** Directories 755, files 644, and `wp-config.php` owned by `root:apache` with mode 640.
8. **Test.** Connect from web01 to db01 as `wpuser` (works) and as `root` (refused), then finish the WordPress setup in the browser.

## Screenshots

### The VPC
![The wp-vpv VPC in the AWS console](screenshots/01-vpc-wp-vpv.png)
*The custom VPC `wp-vpv` next to the default VPC, right after the subnets were associated with `wp-public-rt`.*

![Associating web-subnet with the route table](screenshots/02-web-subnet-route-table.png)
*Associating `web-subnet` (10.0.1.0/24) with the route table.*

### Installing WordPress on web01
![Downloading and extracting WordPress](screenshots/03-wordpress-download.png)
*Downloading the latest WordPress and extracting it into the Apache web root.*

![Locking down wp-config.php](screenshots/04-wp-config-permissions.png)
*Checking `wp-config.php` for syntax errors, then setting ownership and permissions so only root can write it and only the `apache` group can read it.*

### Proving the database is locked down
![wpuser connects, root is refused](screenshots/05-db-access-test.png)
*From web01, `wpuser` connects to db01, while `root` is refused with "Access denied". Only the WordPress account can reach the database, and only from the web server.*

### The finished site
![WordPress admin dashboard](screenshots/06-wordpress-dashboard.png)
*The WordPress 7.1.5 admin dashboard.*

![The live WordPress site](screenshots/07-live-site.png)
*The public site, served by web01 with its content stored on db01.*

## Troubleshooting

Most of the problems were configuration details, not software faults.

| Problem | Cause | Fix |
| --- | --- | --- |
| Site timed out in the browser | `web-sg` was saved with only an SSH rule | Added an inbound HTTP 80 rule for my /32 address |
| "Error establishing a database connection" | A command-line test from web01 worked, so the network was fine. The credentials in `wp-config.php` were wrong | Fixed the database settings in `wp-config.php` |
| SSH refused the key as "unprotected" on Windows | `chmod` does not exist in PowerShell, and the `.pem` was readable by other accounts | Used `icacls` to remove inherited permissions and grant read to my user only |

<details>
<summary>Screenshots of each problem</summary>

![HTTP timeout](screenshots/08-troubleshoot-http-timeout.png)
*The site timing out before the HTTP rule was added.*

![Database connection error](screenshots/09-troubleshoot-db-error.png)
*WordPress could not log in to the database until `wp-config.php` was fixed.*

![Fixing key permissions with icacls](screenshots/10-troubleshoot-key-permissions.png)
*Locking down the key file with `icacls` in PowerShell.*

</details>

## What I learned

- **Network segmentation is layered.** Separate subnets, security groups that reference each other, a bind address and host-limited database accounts each block a different path.
- **Security groups can reference other security groups.** Allowing 3306 from `web-sg` instead of an IP keeps the rule correct even if the web server changes.
- **Test from the command line first.** A PHP one-liner from web01 showed the network was fine, which pointed straight at `wp-config.php`.
- **Linux administration basics:** users and `wheel`, `sudo`, `systemctl`, `dnf`, file ownership and modes, SELinux status, and shell history.
- **Windows SSH has its own quirks.** Key permissions are set with `icacls`, not `chmod`.
- **Cloud labs are temporary.** I rebuilt the whole environment in a new account, so Elastic IPs changed and documented values had to stay generic.

## Security notes

This repository contains no private keys, AWS credentials, database passwords or real `wp-config.php`. Values like `YOUR_DB_PASSWORD` are placeholders. The public IPs that appear in a few screenshots belonged to temporary AWS Academy lab instances.

## Context

Built in an AWS Academy Learner Lab for a Linux course, December 2026.
