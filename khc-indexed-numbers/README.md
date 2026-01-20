# KHC Indexed Numbers

A WordPress plugin for centralized, AI-assisted management of indexed compliance numbers used in health benefits administration.

## Overview

KHC Indexed Numbers provides a robust solution for tracking and maintaining regulatory indexed values that change annually, such as HSA contribution limits, ACA affordability percentages, and other IRS/DOL thresholds. The plugin leverages OpenAI to automatically detect when indexed numbers may be outdated and flags them for administrator review.

## Features

### Registry Management
- Add, edit, and delete indexed numbers through an intuitive admin interface
- Organize numbers by family/category (e.g., HSA, ACA, COBRA)
- Track effective years, guidance types, and official citations
- Support for multiple value units: currency ($), percentage (%), or raw numbers

### AI-Powered Update Detection
- Automated weekly checks using OpenAI to identify potentially outdated values
- AI analyzes current stored values against its knowledge of regulatory updates
- Pending updates queue for administrator review before changes are applied
- Manual trigger option for on-demand AI checks
- Debug log for transparency into AI decision-making

### Shortcode Integration
Display indexed numbers anywhere in your WordPress content:

```
[indexed_number key="hsa_individual_limit"]
[indexed_number key="hsa_individual_limit" format="currency"]
[indexed_number key="aca_affordability" format="percent"]
[indexed_number key="hsa_individual_limit" format="currency" show_cite="true"]
```

**Shortcode Parameters:**
| Parameter | Values | Description |
|-----------|--------|-------------|
| `key` | string | The unique identifier for the indexed number (required) |
| `format` | `raw`, `currency`, `percent` | How to format the output value |
| `show_cite` | `true`, `false` | Whether to display the Bluebook citation |

### Admin Dashboard
- **Indexed Numbers Registry**: Main interface for managing all indexed values
- **Pending Updates**: Review and approve/reject AI-flagged updates
- **AI Debug Log**: View detailed logs of AI check operations

## Technology Stack

| Component | Technology |
|-----------|------------|
| Platform | WordPress 5.0+ |
| Language | PHP 7.4+ |
| Database | MySQL (WordPress native) |
| AI Integration | OpenAI API (GPT) |
| Scheduling | WordPress Cron |

## Installation

1. Download the plugin files
2. Upload the `khc-indexed-numbers` folder to `/wp-content/plugins/`
3. Activate the plugin through the WordPress 'Plugins' menu
4. Navigate to **Indexed Numbers** in the admin menu to begin configuration

## Configuration

### OpenAI API Key
The plugin requires an OpenAI API key for the AI update detection feature. Configure this in your WordPress installation according to your preferred secrets management approach.

### Database Tables
Upon activation, the plugin automatically creates two custom database tables:
- `{prefix}_khc_indexed_numbers` - Stores the indexed number registry
- `{prefix}_khc_indexed_number_updates` - Stores pending AI-flagged updates

## Data Structure

Each indexed number record includes:
- **Key**: Unique identifier for shortcode reference
- **Family**: Category grouping (HSA, ACA, COBRA, etc.)
- **Description**: Human-readable explanation
- **Current Value**: The numeric value
- **Unit**: Currency, percentage, or number
- **Effective Period**: Tax year, plan year, calendar year, or other
- **Effective Year**: The year the value applies to
- **Guidance Type**: Type of regulatory guidance (Rev. Proc., Notice, etc.)
- **Bluebook Citation**: Official citation reference
- **Status**: Active or inactive

## Security

- All admin actions protected by WordPress nonces
- Capability checks ensure only authorized users can modify data
- Direct file access prevention
- Prepared SQL statements to prevent injection attacks

## Requirements

- WordPress 5.0 or higher
- PHP 7.4 or higher
- MySQL 5.6 or higher
- OpenAI API key (for AI features)

## Author

**Kinney Health Compliance**

## Version

0.1.0

## License

Proprietary - All rights reserved.
