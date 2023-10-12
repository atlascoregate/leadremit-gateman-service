## Welcome to Gateman Core

## Lunching service on your local
- Run ./staging-deployment.sh *This starts the gateman-core service*

### Adding a new DCR Provider
 **Step 1:**
 Create a new directory with the name of the new provider in the location: *App\ThirdParty\Collection*
 
 **Step 2:**
 Create new files following the format of prefixing the provider name as follows:
 - providerConstants.php
 - providerGateway.php
 - ProviderRepository.php
 - ProviderEncryption.php (Optional)
 
 **providerConstants:**  
 This file should contain constants specific to the current provider implementation.
 > e.g const PROVIDER_CONST = "Constant Value"
 
**providerGateway:**
This class should implement methods in *App\Interface\CollectionInterface*
These methods include:


https://stackedit.io/app