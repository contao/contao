<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao;

use Doctrine\DBAL\Types\Types;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Authenticates and initializes user objects
 *
 * The class supports user authentication, login and logout, persisting the
 * session data and initializing the user object from a database row. It
 * functions as abstract parent class for the "BackendUser" and "FrontendUser"
 * classes of the core.
 *
 * Usage:
 *
 *     $user = BackendUser::getInstance();
 *
 *     if ($user->findBy('username', 'leo'))
 *     {
 *         echo $user->name;
 *     }
 *
 * @property integer           $id
 * @property integer           $tstamp
 * @property string|null       $username
 * @property string            $name
 * @property string            $email
 * @property string            $language
 * @property string            $backendTheme
 * @property integer           $backendWidth
 * @property string            $uploader
 * @property boolean           $showHelp
 * @property boolean           $thumbnails
 * @property boolean           $useRTE
 * @property boolean           $useCE
 * @property boolean           $doNotCollapse
 * @property string            $password
 * @property boolean           $pwChange
 * @property boolean           $admin
 * @property string|array|null $groups
 * @property string            $inherit
 * @property string|array|null $modules
 * @property string|array|null $themes
 * @property string|array|null $elements
 * @property string|array|null $fields
 * @property string|array|null $pagemounts
 * @property string|array|null $alpty
 * @property string|array|null $filemounts
 * @property string|array|null $fop
 * @property string|array|null $imageSizes
 * @property string|array|null $forms
 * @property string|array|null $formp
 * @property string|array|null $amg
 * @property boolean           $disable
 * @property string|integer    $start
 * @property string|integer    $stop
 * @property string|array|null $session
 * @property integer           $dateAdded
 * @property string|null       $secret
 * @property boolean           $useTwoFactor
 * @property integer           $lastLogin
 * @property integer           $currentLogin
 * @property string|null       $backupCodes
 * @property integer           $trustedTokenVersion
 * @property string            $firstname
 * @property string            $lastname
 * @property integer           $dateOfBirth
 * @property string            $gender
 * @property string            $company
 * @property string            $street
 * @property string            $postal
 * @property string            $city
 * @property string            $state
 * @property string            $country
 * @property string            $phone
 * @property string            $mobile
 * @property string            $fax
 * @property string            $website
 * @property boolean           $login
 * @property boolean           $assignDir
 * @property string            $homeDir
 *
 * @property object $objImport
 * @property object $objAuth
 * @property object $objLogin
 * @property object $objLogout
 */
abstract class User extends System implements UserInterface, EquatableInterface, PasswordAuthenticatedUserInterface
{
	/**
	 * Object instance (Singleton)
	 * @var User
	 */
	protected static $objInstance;

	/**
	 * User ID
	 * @var integer
	 */
	protected $intId;

	/**
	 * IP address
	 * @var string
	 */
	protected $strIp;

	/**
	 * Authentication hash
	 * @var string
	 * @deprecated Deprecated since Contao 5.0, to be removed in Contao 6.
	 */
	protected $strHash;

	/**
	 * Table
	 * @var string
	 */
	protected $strTable;

	/**
	 * Cookie name
	 * @var string
	 * @deprecated Deprecated since Contao 5.0, to be removed in Contao 6.
	 */
	protected $strCookie;

	/**
	 * Data
	 * @var array
	 */
	protected $arrData = array();

	/**
	 * Symfony authentication roles
	 * @var array
	 */
	protected $roles = array();

	/**
	 * Two-factor fingerprint used for session invalidation
	 * @var string|false|null
	 */
	private $twoFactorFingerprint;

	/**
	 * Prevent cloning of the object (Singleton)
	 */
	final public function __clone()
	{
	}

	/**
	 * Set an object property
	 *
	 * @param string $strKey   The property name
	 * @param mixed  $varValue The property value
	 */
	public function __set($strKey, $varValue)
	{
		$this->arrData[$strKey] = $varValue;
	}

	/**
	 * Return an object property
	 *
	 * @param string $strKey The property name
	 *
	 * @return mixed The property value
	 */
	public function __get($strKey)
	{
		return $this->arrData[$strKey] ?? parent::__get($strKey);
	}

	/**
	 * Check whether a property is set
	 *
	 * @param string $strKey The property name
	 *
	 * @return boolean True if the property is set
	 */
	public function __isset($strKey)
	{
		return isset($this->arrData[$strKey]);
	}

	/**
	 * Get a string representation of the user
	 *
	 * @return string The string representation
	 */
	public function __toString()
	{
		if (!$this->intId)
		{
			return 'anon.';
		}

		return $this->username ?: ($this->getTable() . '.' . $this->intId);
	}

	/**
	 * Instantiate a new user object (Factory)
	 *
	 * @return static The object instance
	 */
	public static function getInstance()
	{
		if (static::$objInstance === null)
		{
			static::$objInstance = new static();
		}

		return static::$objInstance;
	}

	/**
	 * Return the table name
	 *
	 * @return string
	 */
	public function getTable()
	{
		return $this->strTable;
	}

	/**
	 * Return the current record as associative array
	 *
	 * @return array
	 */
	public function getData()
	{
		return $this->arrData;
	}

	/**
	 * Find a user in the database
	 *
	 * @param string $strColumn The field name
	 * @param mixed  $varValue  The field value
	 *
	 * @return boolean True if the user was found
	 */
	public function findBy($strColumn, $varValue)
	{
		$objResult = Database::getInstance()
			->prepare("SELECT * FROM " . $this->strTable . " WHERE " . Database::quoteIdentifier($strColumn) . "=?")
			->limit(1)
			->execute($varValue);

		if ($objResult->numRows > 0)
		{
			/** @var class-string<Model> $strModelClass */
			$strModelClass = Model::getClassFromTable($this->strTable);
			$this->arrData = array();

			foreach ($objResult->row() as $strKey => $varData)
			{
				$this->arrData[$strKey] = $strModelClass::convertToPhpValue($strKey, $varData);
			}

			// Expand virtual fields
			$this->arrData = System::getContainer()->get('contao.data_container.virtual_fields_handler')->expandFields($this->arrData, $this->strTable);

			return true;
		}

		return false;
	}

	/**
	 * Update the current record
	 */
	public function save()
	{
		$db = Database::getInstance();

		// Combine virtual fields
		$arrData = System::getContainer()->get('contao.data_container.virtual_fields_handler')->combineFields($this->arrData, $this->strTable);

		$arrFields = $db->getFieldNames($this->strTable);
		$arrSet = array_intersect_key($arrData, array_flip($arrFields));
		$arrTypes = array_map(fn (string $k) => \in_array($k, DcaExtractor::getInstance($this->strTable)->getVirtualTargets()) ? Types::JSON : null, array_keys($arrSet));

		$db->prepare("UPDATE " . $this->strTable . " %s WHERE id=?")
			->set($arrSet)
			->query('', array(...array_values($arrSet), $this->id), $arrTypes);
	}

	/**
	 * Return true if the user is member of a particular group
	 *
	 * @param mixed $ids A single group ID or an array of group IDs
	 *
	 * @return boolean True if the user is a member of the group
	 *
	 * @deprecated Deprecated since Contao 5.0, to be removed in Contao 6.
	 */
	public function isMemberOf($ids)
	{
		trigger_deprecation('contao/core-bundle', '5.0', 'Using "%s()" is deprecated and will no longer work in Contao 6. Use the "ContaoCorePermissions::MEMBER_IN_GROUPS" permission instead.', __METHOD__);

		// Filter non-numeric values
		$ids = array_filter((array) $ids, static function ($val) { return (string) (int) $val === (string) $val; });

		if (empty($ids))
		{
			return false;
		}

		$groups = StringUtil::deserialize($this->groups, true);

		// No groups assigned
		if (empty($groups))
		{
			return false;
		}

		return \count(array_intersect($ids, $groups)) > 0;
	}

	/**
	 * Set all user properties from a database record
	 */
	abstract protected function setUserFromDb();

	/**
	 * {@inheritdoc}
	 */
	public function getRoles(): array
	{
		return array();
	}

	public static function loadUserByIdentifier(string $identifier): self|null
	{
		return self::loadUserBy('username', $identifier);
	}

	public static function loadUserById(int $id): self|null
	{
		return self::loadUserBy('id', $id);
	}

	public static function loadUserBy(string $column, mixed $value): self|null
	{
		$user = new static();

		// Load the user object
		if ($user->findBy($column, $value) === false)
		{
			return null;
		}

		$user->setUserFromDb();

		return $user;
	}

	/**
	 * {@inheritdoc}
	 */
	public function getUserIdentifier(): string
	{
		if (null === $this->username)
		{
			throw new \RuntimeException('Missing username in User object');
		}

		if (!\is_string($this->username))
		{
			throw new \RuntimeException(\sprintf('Invalid type "%s" for username', \gettype($this->username)));
		}

		return $this->username;
	}

	/**
	 * @see PasswordAuthenticatedUserInterface
	 */
	public function getPassword(): string|null
	{
		return $this->password;
	}

	public function setPassword(#[\SensitiveParameter] string|null $password): self
	{
		$this->password = $password;

		return $this;
	}

	public function __serialize(): array
	{
		return array
		(
			'id' => $this->id,
			'username' => $this->username,
			'password' => $this->password,
			'disable' => $this->disable,
			'start' => $this->start,
			'stop' => $this->stop,
			'twoFactorFingerprint' => $this->getTwoFactorFingerprint(),
		);
	}

	public function __unserialize(array $data): void
	{
		if (array_keys($data) != array('id', 'username', 'password', 'disable', 'start', 'stop', 'twoFactorFingerprint'))
		{
			// Backwards compatibility
			if (array_keys($data) != array('id', 'username', 'password', 'disable', 'start', 'stop'))
			{
				return;
			}

			// Invalidate old sessions
			$data['twoFactorFingerprint'] = 'invalidate';
		}

		list($this->id, $this->username, $this->password, $this->disable, $this->start, $this->stop, $this->twoFactorFingerprint) = array_values($data);
	}

	/**
	 * {@inheritdoc}
	 */
	public function eraseCredentials(): void
	{
	}

	/**
	 * {@inheritdoc}
	 */
	public function isEqualTo(UserInterface $user): bool
	{
		if (!$user instanceof self)
		{
			return false;
		}

		if ($this->getRoles() !== $user->getRoles())
		{
			return false;
		}

		if ($this->password !== $user->password)
		{
			return false;
		}

		if ($this->disable !== $user->disable)
		{
			return false;
		}

		if (($this->start !== '' && $this->start > time()) || ($user->start !== '' && $user->start > time()))
		{
			return false;
		}

		if (($this->stop !== '' && $this->stop <= time()) || ($user->stop !== '' && $user->stop <= time()))
		{
			return false;
		}

		if ($this->getTwoFactorFingerprint() !== $user->getTwoFactorFingerprint())
		{
			return false;
		}

		return true;
	}

	public function getDisplayName(): string
	{
		throw new \BadMethodCallException(\sprintf('%s not implemented in %s.', __FUNCTION__, self::class));
	}

	public function getPasskeyUserHandle(): string
	{
		throw new \BadMethodCallException(\sprintf('%s not implemented in %s.', __FUNCTION__, self::class));
	}

	private function getTwoFactorFingerprint(): false|string
	{
		if (null !== $this->twoFactorFingerprint)
		{
			return $this->twoFactorFingerprint;
		}

		if (!$this->useTwoFactor)
		{
			return false;
		}

		return hash('sha256', $this->secret);
	}
}
