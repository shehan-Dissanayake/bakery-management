-- MySQL dump 10.13  Distrib 8.0.43, for Win64 (x86_64)
--
-- Host: localhost    Database: bakery_dev
-- ------------------------------------------------------
-- Server version	8.0.43

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `customer_order_lines`
--

DROP TABLE IF EXISTS `customer_order_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_order_lines` (
  `order_line_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `quantity_ordered` int unsigned NOT NULL,
  `selling_unit_price` decimal(12,2) NOT NULL,
  PRIMARY KEY (`order_line_id`),
  KEY `fk_order_line_order` (`order_id`),
  KEY `fk_order_line_variant` (`variant_id`),
  CONSTRAINT `fk_order_line_order` FOREIGN KEY (`order_id`) REFERENCES `customer_orders` (`order_id`),
  CONSTRAINT `fk_order_line_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`),
  CONSTRAINT `chk_order_line_price` CHECK ((`selling_unit_price` > 0)),
  CONSTRAINT `chk_order_line_quantity` CHECK ((`quantity_ordered` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `customer_orders`
--

DROP TABLE IF EXISTS `customer_orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `customer_orders` (
  `order_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_reference` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `submission_key` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `customer_name` varchar(150) NOT NULL,
  `customer_phone` varchar(32) NOT NULL,
  `fulfilling_outlet_id` bigint unsigned DEFAULT NULL,
  `status` enum('SUBMITTED','SOURCING','CONFIRMED','FULFILLED','CANCELLED') NOT NULL DEFAULT 'SUBMITTED',
  `submitted_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uq_customer_order_reference` (`order_reference`),
  UNIQUE KEY `uq_customer_submission_key` (`submission_key`),
  KEY `fk_customer_order_outlet` (`fulfilling_outlet_id`),
  KEY `ix_customer_order_queue` (`status`,`submitted_at`),
  CONSTRAINT `fk_customer_order_outlet` FOREIGN KEY (`fulfilling_outlet_id`) REFERENCES `outlets` (`outlet_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `outlets`
--

DROP TABLE IF EXISTS `outlets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `outlets` (
  `outlet_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_name` varchar(150) NOT NULL,
  `address` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`outlet_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pos_item_mappings`
--

DROP TABLE IF EXISTS `pos_item_mappings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_item_mappings` (
  `outlet_id` bigint unsigned NOT NULL,
  `pos_item_code` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  PRIMARY KEY (`outlet_id`,`pos_item_code`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `pos_item_mappings_ibfk_1` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`outlet_id`),
  CONSTRAINT `pos_item_mappings_ibfk_2` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pos_sale_imports`
--

DROP TABLE IF EXISTS `pos_sale_imports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_sale_imports` (
  `import_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` bigint unsigned NOT NULL,
  `pos_transaction_ref` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `payload` json NOT NULL,
  `processing_status` enum('PENDING','PROCESSED','DUPLICATE','REQUIRES_REVIEW') NOT NULL DEFAULT 'PENDING',
  `review_reason` varchar(255) DEFAULT NULL,
  `sale_id` bigint unsigned DEFAULT NULL,
  `received_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`import_id`),
  KEY `sale_id` (`sale_id`),
  KEY `ix_import_reference` (`outlet_id`,`pos_transaction_ref`),
  KEY `ix_import_queue` (`processing_status`,`received_at`),
  CONSTRAINT `pos_sale_imports_ibfk_1` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`outlet_id`),
  CONSTRAINT `pos_sale_imports_ibfk_2` FOREIGN KEY (`sale_id`) REFERENCES `pos_sales` (`sale_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pos_sale_lines`
--

DROP TABLE IF EXISTS `pos_sale_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_sale_lines` (
  `sale_line_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `sale_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `quantity_sold` int unsigned NOT NULL,
  `actual_unit_price` decimal(12,2) NOT NULL,
  PRIMARY KEY (`sale_line_id`),
  KEY `sale_id` (`sale_id`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `pos_sale_lines_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `pos_sales` (`sale_id`),
  CONSTRAINT `pos_sale_lines_ibfk_2` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`),
  CONSTRAINT `chk_sale_price` CHECK ((`actual_unit_price` >= 0)),
  CONSTRAINT `chk_sale_quantity` CHECK ((`quantity_sold` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `pos_sales`
--

DROP TABLE IF EXISTS `pos_sales`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pos_sales` (
  `sale_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `outlet_id` bigint unsigned NOT NULL,
  `pos_transaction_ref` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `sold_at` datetime(6) NOT NULL,
  `order_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`sale_id`),
  UNIQUE KEY `uq_outlet_pos_sale` (`outlet_id`,`pos_transaction_ref`),
  KEY `ix_outlet_sales_time` (`outlet_id`,`sold_at`),
  KEY `fk_pos_sale_order` (`order_id`),
  CONSTRAINT `fk_pos_sale_order` FOREIGN KEY (`order_id`) REFERENCES `customer_orders` (`order_id`),
  CONSTRAINT `pos_sales_ibfk_1` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`outlet_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `product_submissions`
--

DROP TABLE IF EXISTS `product_submissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_submissions` (
  `submission_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint unsigned NOT NULL,
  `submitted_name` varchar(150) NOT NULL,
  `submitted_description` text,
  `weight_grams` decimal(10,3) NOT NULL,
  `status` enum('PENDING','APPROVED','MATCHED_EXISTING','REJECTED') NOT NULL DEFAULT 'PENDING',
  `matched_variant_id` bigint unsigned DEFAULT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `submitted_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `reviewed_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`submission_id`),
  KEY `supplier_id` (`supplier_id`),
  KEY `matched_variant_id` (`matched_variant_id`),
  KEY `reviewed_by` (`reviewed_by`),
  CONSTRAINT `product_submissions_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`),
  CONSTRAINT `product_submissions_ibfk_2` FOREIGN KEY (`matched_variant_id`) REFERENCES `product_variants` (`variant_id`),
  CONSTRAINT `product_submissions_ibfk_3` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_submission_review` CHECK ((((`status` = _utf8mb4'PENDING') and (`reviewed_by` is null) and (`reviewed_at` is null) and (`matched_variant_id` is null)) or ((`status` = _utf8mb4'REJECTED') and (`reviewed_by` is not null) and (`reviewed_at` is not null) and (`matched_variant_id` is null)) or ((`status` in (_utf8mb4'APPROVED',_utf8mb4'MATCHED_EXISTING')) and (`reviewed_by` is not null) and (`reviewed_at` is not null) and (`matched_variant_id` is not null)))),
  CONSTRAINT `chk_submission_weight` CHECK ((`weight_grams` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `product_variants`
--

DROP TABLE IF EXISTS `product_variants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `product_variants` (
  `variant_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint unsigned NOT NULL,
  `weight_grams` decimal(10,3) NOT NULL,
  `sku` varchar(64) NOT NULL,
  PRIMARY KEY (`variant_id`),
  UNIQUE KEY `sku` (`sku`),
  UNIQUE KEY `uq_product_weight` (`product_id`,`weight_grams`),
  CONSTRAINT `product_variants_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`),
  CONSTRAINT `chk_weight_positive` CHECK ((`weight_grams` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `product_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` text,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`product_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `purchase_lines`
--

DROP TABLE IF EXISTS `purchase_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchase_lines` (
  `purchase_line_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `purchase_id` bigint unsigned NOT NULL,
  `offer_id` bigint unsigned NOT NULL,
  `quantity_ordered` int unsigned NOT NULL,
  `agreed_unit_cost` decimal(12,2) NOT NULL,
  `order_line_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`purchase_line_id`),
  KEY `purchase_id` (`purchase_id`),
  KEY `offer_id` (`offer_id`),
  KEY `fk_purchase_line_order_line` (`order_line_id`),
  CONSTRAINT `fk_purchase_line_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `customer_order_lines` (`order_line_id`),
  CONSTRAINT `purchase_lines_ibfk_1` FOREIGN KEY (`purchase_id`) REFERENCES `purchases` (`purchase_id`),
  CONSTRAINT `purchase_lines_ibfk_2` FOREIGN KEY (`offer_id`) REFERENCES `supplier_offers` (`offer_id`),
  CONSTRAINT `chk_purchase_cost` CHECK ((`agreed_unit_cost` > 0)),
  CONSTRAINT `chk_purchase_quantity` CHECK ((`quantity_ordered` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `purchases`
--

DROP TABLE IF EXISTS `purchases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `purchases` (
  `purchase_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint unsigned NOT NULL,
  `receiving_outlet_id` bigint unsigned DEFAULT NULL,
  `recorded_by` bigint unsigned NOT NULL,
  `purchased_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`purchase_id`),
  KEY `supplier_id` (`supplier_id`),
  KEY `receiving_outlet_id` (`receiving_outlet_id`),
  KEY `recorded_by` (`recorded_by`),
  CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`),
  CONSTRAINT `purchases_ibfk_2` FOREIGN KEY (`receiving_outlet_id`) REFERENCES `outlets` (`outlet_id`),
  CONSTRAINT `purchases_ibfk_3` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `retail_prices`
--

DROP TABLE IF EXISTS `retail_prices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `retail_prices` (
  `retail_price_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `variant_id` bigint unsigned NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `effective_from` datetime(6) NOT NULL,
  `set_by` bigint unsigned NOT NULL,
  PRIMARY KEY (`retail_price_id`),
  UNIQUE KEY `uq_variant_price_time` (`variant_id`,`effective_from`),
  KEY `set_by` (`set_by`),
  CONSTRAINT `retail_prices_ibfk_1` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`),
  CONSTRAINT `retail_prices_ibfk_2` FOREIGN KEY (`set_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_retail_price` CHECK ((`unit_price` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `stock_batches`
--

DROP TABLE IF EXISTS `stock_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_batches` (
  `batch_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `purchase_line_id` bigint unsigned NOT NULL,
  `quantity_received` int unsigned NOT NULL,
  `quantity_remaining` int unsigned NOT NULL,
  `expiry_date` date NOT NULL,
  `received_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`batch_id`),
  KEY `purchase_line_id` (`purchase_line_id`),
  KEY `ix_batch_expiry` (`expiry_date`),
  CONSTRAINT `stock_batches_ibfk_1` FOREIGN KEY (`purchase_line_id`) REFERENCES `purchase_lines` (`purchase_line_id`),
  CONSTRAINT `chk_batch_quantities` CHECK (((`quantity_received` > 0) and (`quantity_remaining` <= `quantity_received`)))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `stock_movements`
--

DROP TABLE IF EXISTS `stock_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_movements` (
  `movement_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint unsigned NOT NULL,
  `movement_type` enum('RECEIPT','SALE','SUPPLIER_RETURN','WRITE_OFF','WEBSITE_FULFILLMENT') NOT NULL,
  `quantity_change` bigint NOT NULL,
  `occurred_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `performed_by` bigint unsigned DEFAULT NULL,
  `sale_line_id` bigint unsigned DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `reservation_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`movement_id`),
  UNIQUE KEY `uq_movement_reservation` (`reservation_id`),
  KEY `performed_by` (`performed_by`),
  KEY `sale_line_id` (`sale_line_id`),
  KEY `ix_batch_movements` (`batch_id`,`occurred_at`),
  CONSTRAINT `fk_movement_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `stock_reservations` (`reservation_id`),
  CONSTRAINT `stock_movements_ibfk_1` FOREIGN KEY (`batch_id`) REFERENCES `stock_batches` (`batch_id`),
  CONSTRAINT `stock_movements_ibfk_2` FOREIGN KEY (`performed_by`) REFERENCES `users` (`user_id`),
  CONSTRAINT `stock_movements_ibfk_3` FOREIGN KEY (`sale_line_id`) REFERENCES `pos_sale_lines` (`sale_line_id`),
  CONSTRAINT `chk_movement_direction_v2` CHECK ((((`movement_type` = _utf8mb4'RECEIPT') and (`quantity_change` > 0)) or ((`movement_type` <> _utf8mb4'RECEIPT') and (`quantity_change` < 0)))),
  CONSTRAINT `chk_movement_source_v2` CHECK ((((`movement_type` = _utf8mb4'SALE') and (`sale_line_id` is not null) and (`performed_by` is null)) or ((`movement_type` = _utf8mb4'WEBSITE_FULFILLMENT') and (`sale_line_id` is null) and (`reservation_id` is not null) and (`performed_by` is not null)) or ((`movement_type` in (_utf8mb4'RECEIPT',_utf8mb4'SUPPLIER_RETURN',_utf8mb4'WRITE_OFF')) and (`sale_line_id` is null) and (`reservation_id` is null) and (`performed_by` is not null))))
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `stock_reservations`
--

DROP TABLE IF EXISTS `stock_reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_reservations` (
  `reservation_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `order_line_id` bigint unsigned NOT NULL,
  `batch_id` bigint unsigned NOT NULL,
  `quantity_reserved` int unsigned NOT NULL,
  `status` enum('ACTIVE','RELEASED','FULFILLED') NOT NULL DEFAULT 'ACTIVE',
  `reserved_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `closed_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`reservation_id`),
  KEY `ix_reservation_batch_status` (`batch_id`,`status`),
  KEY `ix_reservation_order_status` (`order_line_id`,`status`),
  CONSTRAINT `fk_reservation_batch` FOREIGN KEY (`batch_id`) REFERENCES `stock_batches` (`batch_id`),
  CONSTRAINT `fk_reservation_order_line` FOREIGN KEY (`order_line_id`) REFERENCES `customer_order_lines` (`order_line_id`),
  CONSTRAINT `chk_reservation_lifecycle` CHECK ((((`status` = _utf8mb4'ACTIVE') and (`closed_at` is null)) or ((`status` in (_utf8mb4'RELEASED',_utf8mb4'FULFILLED')) and (`closed_at` is not null) and (`closed_at` >= `reserved_at`)))),
  CONSTRAINT `chk_reservation_quantity` CHECK ((`quantity_reserved` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `supplier_offers`
--

DROP TABLE IF EXISTS `supplier_offers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `supplier_offers` (
  `offer_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `supplier_id` bigint unsigned NOT NULL,
  `variant_id` bigint unsigned NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`offer_id`),
  UNIQUE KEY `uq_supplier_variant` (`supplier_id`,`variant_id`),
  KEY `ix_offer_comparison` (`variant_id`,`is_active`,`unit_cost`),
  CONSTRAINT `supplier_offers_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`),
  CONSTRAINT `supplier_offers_ibfk_2` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`),
  CONSTRAINT `chk_offer_cost` CHECK ((`unit_cost` > 0))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `suppliers`
--

DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `suppliers` (
  `supplier_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `contact_phone` varchar(32) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`supplier_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `user_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(254) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('SUPPLIER','PURCHASING_STAFF','OUTLET_STAFF','BUSINESS_OWNER') NOT NULL,
  `supplier_id` bigint unsigned DEFAULT NULL,
  `outlet_id` bigint unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`),
  KEY `supplier_id` (`supplier_id`),
  KEY `outlet_id` (`outlet_id`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`),
  CONSTRAINT `users_ibfk_2` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`outlet_id`),
  CONSTRAINT `chk_user_assignment_v2` CHECK ((((`role` = _utf8mb4'SUPPLIER') and (`supplier_id` is not null) and (`outlet_id` is null)) or ((`role` = _utf8mb4'OUTLET_STAFF') and (`outlet_id` is not null) and (`supplier_id` is null)) or ((`role` in (_utf8mb4'PURCHASING_STAFF',_utf8mb4'BUSINESS_OWNER')) and (`supplier_id` is null) and (`outlet_id` is null))))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-03 13:52:42
